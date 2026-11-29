<?php

namespace Tests\Unit;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\PembelianToken;
use App\Models\PengaturanPengguna;
use App\Models\SisaKwh;
use App\Models\User;
use App\Notifications\PengingatTokenNotification;
use App\Services\PengingatTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * PBI 09 — contoh angka dari docs/pbi/PBI-09-pengingat-token.md. "Sekarang" = Rabu 21 Okt 2026 08:00.
 * Data disiapkan dengan createQuietly() supaya observer tidak ikut memanggil periksa(),
 * kecuali di dua test observer di bagian bawah.
 */
class PengingatTokenServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('id');
        Carbon::setTestNow('2026-10-21 08:00:00');
        Notification::fake();
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_satu_pembacaan_9_kwh_tanpa_data_lain_dikirim(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');

        // rata bawaan 3,0 kWh/hari → 9 ÷ 3 = 3 hari ≤ batas 3 → habis Sabtu 24 Okt 08:00
        $this->assertTrue($this->service()->periksa($this->user));

        Notification::assertSentTo($this->user, PengingatTokenNotification::class, function (PengingatTokenNotification $n) {
            return $n->jenis() === 'pengingat_token'
                && $n->judul() === 'Token hampir habis'
                && $n->pesan() === 'Token diperkirakan habis dalam 3 hari (Sabtu, 24 Okt 2026). Segera beli token.'
                && $n->url() === route('analisis.prediksi')
                && $n->kirimEmail($this->user) === false
                && $n->via($this->user) === ['database']
                && $n->toArray($this->user) === [
                    'jenis' => 'pengingat_token',
                    'judul' => 'Token hampir habis',
                    'pesan' => 'Token diperkirakan habis dalam 3 hari (Sabtu, 24 Okt 2026). Segera beli token.',
                    'url' => route('analisis.prediksi'),
                ];
        });
        $this->assertTrue($this->pengaturan()->pengingat_terakhir_pada->equalTo(now()));
    }

    public function test_data_pbi08_sembilan_hari_tidak_dikirim(): void
    {
        $this->dataPbi08();

        // rata 22 ÷ 7 = 3,1429 → 30 ÷ 3,1429 = 9,55 → floor 9 > batas 3
        $this->assertFalse($this->service()->periksa($this->user));

        Notification::assertNothingSent();
    }

    public function test_data_pbi08_dengan_batas_10_dikirim(): void
    {
        $this->dataPbi08();
        PengaturanPengguna::factory()->for($this->user)->create(['pengingat_batas_hari' => 10]);

        // 9 ≤ 10; habis 24 Okt 2026 pukul 09:05
        $this->assertTrue($this->service()->periksa($this->user));

        Notification::assertSentTo($this->user, PengingatTokenNotification::class,
            fn (PengingatTokenNotification $n) => $n->pesan() === 'Token diperkirakan habis dalam 9 hari (Sabtu, 24 Okt 2026). Segera beli token.');
    }

    public function test_tidak_dikirim_dua_kali_dalam_satu_siklus(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');

        $this->assertTrue($this->service()->periksa($this->user));
        $this->travel(2)->hours();
        $this->assertFalse($this->service()->periksa($this->user->refresh()));

        Notification::assertSentToTimes($this->user, PengingatTokenNotification::class, 1);
    }

    public function test_pembelian_baru_memulai_siklus_baru(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');
        $this->assertTrue($this->service()->periksa($this->user));

        // Maju 1 jam dulu: created_at harus > pengingat_terakhir_pada, bukan sama dengan
        $this->travel(1)->hours();
        PembelianToken::factory()->for($this->user)->createQuietly(['tanggal_beli' => today()]);

        // Sisa masih 9 kWh (belum ada pembacaan baru) → 3 hari ≤ 3 → dikirim lagi
        $this->assertTrue($this->service()->periksa($this->user->refresh()));
        Notification::assertSentToTimes($this->user, PengingatTokenNotification::class, 2);
    }

    public function test_pembelian_sebelum_pengingat_tidak_memulai_siklus_baru(): void
    {
        PembelianToken::factory()->for($this->user)->createQuietly(['tanggal_beli' => today()]);
        $this->travel(1)->hours();
        $this->sisa(9, now());

        $this->assertTrue($this->service()->periksa($this->user));
        $this->assertFalse($this->service()->periksa($this->user->refresh()));

        Notification::assertSentToTimes($this->user, PengingatTokenNotification::class, 1);
    }

    public function test_pengingat_nonaktif_tidak_pernah_dikirim(): void
    {
        $this->sisa(0, '2026-10-21 08:00:00');
        PengaturanPengguna::factory()->for($this->user)->create(['pengingat_aktif' => false]);

        $this->assertFalse($this->service()->periksa($this->user));
        $this->assertFalse($this->service()->periksa($this->user->refresh(), dariBeranda: true));

        Notification::assertNothingSent();
        $this->assertNull($this->pengaturan()->pengingat_dicek_pada);
    }

    public function test_dari_beranda_hanya_sekali_sehari(): void
    {
        $this->dataPbi08(); // 9 hari → tidak dikirim dengan batas 3

        $this->assertFalse($this->service()->periksa($this->user, dariBeranda: true));
        $this->assertTrue($this->pengaturan()->pengingat_dicek_pada->isSameDay(today()));

        // Batas dinaikkan ke 10 (seharusnya terkirim), tapi Beranda sudah dicek hari ini → langsung false
        $this->pengaturan()->update(['pengingat_batas_hari' => 10]);
        $this->assertFalse($this->service()->periksa($this->user->refresh(), dariBeranda: true));
        Notification::assertNothingSent();

        // Besok dicek lagi
        $this->travel(1)->days();
        $this->assertTrue($this->service()->periksa($this->user->refresh(), dariBeranda: true));
        Notification::assertSentToTimes($this->user, PengingatTokenNotification::class, 1);
    }

    public function test_belum_pernah_input_sisa_kwh_tidak_dikirim(): void
    {
        $this->assertFalse($this->service()->periksa($this->user));

        Notification::assertNothingSent();
        // Tidak perlu menulis apa pun → baris pengaturan tidak dibuat
        $this->assertDatabaseCount('pengaturan_pengguna', 0);
    }

    public function test_sisa_0_kwh_token_sudah_habis(): void
    {
        $this->sisa(0, '2026-10-21 08:00:00');

        $this->assertTrue($this->service()->periksa($this->user));

        Notification::assertSentTo($this->user, PengingatTokenNotification::class,
            fn (PengingatTokenNotification $n) => $n->judul() === 'Token sudah habis'
                && $n->pesan() === 'Sisa kWh terakhir 0 kWh. Segera beli token.');
    }

    public function test_email_mengikuti_pengaturan_pengguna(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');
        PengaturanPengguna::factory()->for($this->user)->create(['pengingat_email' => true]);

        $this->assertTrue($this->service()->periksa($this->user));

        Notification::assertSentTo($this->user, PengingatTokenNotification::class,
            fn (PengingatTokenNotification $n) => $n->kirimEmail($this->user) === true
                && $n->via($this->user) === ['database', 'mail']);
    }

    public function test_user_tanpa_baris_pengaturan_memakai_bawaan_dan_baris_dibuat_saat_dikirim(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');
        $this->assertDatabaseCount('pengaturan_pengguna', 0);

        $this->assertTrue($this->service()->periksa($this->user));

        $pengaturan = $this->pengaturan();
        $this->assertTrue($pengaturan->pengingat_aktif);
        $this->assertSame(3, $pengaturan->pengingat_batas_hari);
        $this->assertFalse($pengaturan->pengingat_email);
        $this->assertNotNull($pengaturan->pengingat_terakhir_pada);
        $this->assertNull($pengaturan->faktor_emisi);
    }

    public function test_sisa_kurang_dari_satu_hari(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00'));
        $this->sisa(0.5, now());

        // 0,5 ÷ 3,0 = 0,17 hari (± 4 jam) → floor 0 → habis Sabtu 28 Nov 14:00 (keputusan tim 28 Nov)
        $this->assertTrue($this->service()->periksa($this->user));

        Notification::assertSentTo($this->user, PengingatTokenNotification::class,
            fn (PengingatTokenNotification $n) => $n->judul() === 'Token hampir habis'
                && $n->pesan() === 'Token diperkirakan habis kurang dari 1 hari lagi (Sabtu, 28 Nov 2026). Segera beli token.');
    }

    // ---- Observer: dipicu oleh penyimpanan model biasa (tanpa createQuietly) ----

    public function test_observer_membuat_sisa_kwh_memicu_pengingat(): void
    {
        SisaKwh::factory()->for($this->user)->create(['sisa_kwh' => 9, 'dicatat_pada' => now()]);

        Notification::assertSentToTimes($this->user, PengingatTokenNotification::class, 1);
    }

    public function test_observer_pemakaian_harian_menunggu_transaksi_selesai(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');
        $alat = AlatListrik::factory()->for($this->user)->createQuietly();

        DB::transaction(function () use ($alat) {
            PemakaianHarian::factory()->for($alat, 'alatListrik')->create(['tanggal' => '2026-10-20', 'jam_pakai' => 2]);

            // Masih di dalam transaksi → observer belum jalan
            Notification::assertNothingSent();

            PemakaianHarian::factory()->for($alat, 'alatListrik')->create(['tanggal' => '2026-10-21', 'jam_pakai' => 3]);
        });

        // Setelah commit: saved() dipanggil untuk 2 baris, tapi hanya 1 pengingat (1 per siklus)
        Notification::assertSentToTimes($this->user, PengingatTokenNotification::class, 1);
    }

    // ---- Tahap B: kartu Beranda & riwayat halaman Pengingat ----

    public function test_kartu_beranda_null_kalau_tidak_berlaku(): void
    {
        // Belum pernah input sisa kWh
        $this->assertNull($this->service()->kartuBeranda($this->user));

        // Data PBI 08: 9 hari > batas 3 → token aman
        $this->dataPbi08();
        $this->assertNull($this->service()->kartuBeranda($this->user));

        // Batas 10 → berlaku; pengingat dimatikan → null lagi
        $pengaturan = PengaturanPengguna::factory()->for($this->user)->create(['pengingat_batas_hari' => 10]);
        $this->assertNotNull($this->service()->kartuBeranda($this->user->refresh()));

        $pengaturan->update(['pengingat_aktif' => false]);
        $this->assertNull($this->service()->kartuBeranda($this->user->refresh()));
    }

    public function test_kartu_beranda_hampir_habis_tetap_tampil_setelah_pengingat_terkirim(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');
        $this->assertTrue($this->service()->periksa($this->user));

        // Aturan 1 pengingat per siklus tidak berlaku untuk kartu
        $this->assertSame([
            'judul' => 'Token hampir habis',
            'pesan' => 'Token diperkirakan habis dalam 3 hari (Sabtu, 24 Okt 2026). Segera beli token.',
            'habis' => false,
        ], $this->service()->kartuBeranda($this->user->refresh()));
    }

    public function test_kartu_beranda_token_sudah_habis(): void
    {
        $this->sisa(0, '2026-10-21 08:00:00');

        $kartu = $this->service()->kartuBeranda($this->user);

        $this->assertSame('Token sudah habis', $kartu['judul']);
        $this->assertTrue($kartu['habis']);
        // Kartu hanya membaca: tidak membuat baris pengaturan dan tidak mengirim notifikasi
        $this->assertDatabaseCount('pengaturan_pengguna', 0);
        Notification::assertNothingSent();
    }

    public function test_riwayat_hanya_pengingat_token_milik_sendiri_terbaru_dulu_maksimal_10(): void
    {
        foreach (range(1, 12) as $ke) {
            $this->notifikasi($this->user, 'pengingat_token', "Pengingat ke-{$ke}");
            $this->travel(1)->hours();
        }
        $this->notifikasi($this->user, 'lonjakan', 'Lonjakan paling baru');
        $this->notifikasi(User::factory()->create(), 'pengingat_token', 'Pengingat milik orang lain');

        $riwayat = $this->service()->riwayat($this->user);

        $this->assertCount(10, $riwayat);
        $this->assertSame('Pengingat ke-12', $riwayat->first()->data['pesan']);
        $this->assertSame('Pengingat ke-3', $riwayat->last()->data['pesan']);
        $this->assertNotContains('Lonjakan paling baru', $riwayat->pluck('data.pesan'));
        $this->assertNotContains('Pengingat milik orang lain', $riwayat->pluck('data.pesan'));
    }

    private function notifikasi(User $pemilik, string $jenis, string $pesan): void
    {
        $pemilik->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => PengingatTokenNotification::class,
            'data' => ['jenis' => $jenis, 'judul' => 'Judul', 'pesan' => $pesan, 'url' => null],
        ]);
    }

    private function service(): PengingatTokenService
    {
        return app(PengingatTokenService::class);
    }

    private function pengaturan(): PengaturanPengguna
    {
        return $this->user->pengaturanPengguna()->firstOrFail();
    }

    private function sisa(float $kwh, Carbon|string $dicatatPada): SisaKwh
    {
        return SisaKwh::factory()->for($this->user)->createQuietly(['sisa_kwh' => $kwh, 'dicatat_pada' => $dicatatPada]);
    }

    /** Data contoh PBI 08: 40 kWh (7 Okt 20:00) → beli 12 kWh (10 Okt) → 30 kWh (14 Okt 20:00). */
    private function dataPbi08(): void
    {
        $this->sisa(40, '2026-10-07 20:00:00');
        PembelianToken::factory()->for($this->user)->createQuietly(['tanggal_beli' => '2026-10-10', 'jumlah_kwh' => 12]);
        $this->sisa(30, '2026-10-14 20:00:00');
    }
}
