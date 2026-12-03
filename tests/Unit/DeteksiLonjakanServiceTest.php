<?php

namespace Tests\Unit;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\PengaturanPengguna;
use App\Models\PeringatanLonjakan;
use App\Models\SisaKwh;
use App\Models\User;
use App\Notifications\LonjakanPemakaianNotification;
use App\Services\DeteksiLonjakanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * PBI 22 — contoh angka dari docs/pbi/PBI-22-deteksi-lonjakan.md (cek tanggal 8 Okt 2026).
 * Kipas dibuat 1.000 W × 1 supaya kWh = jam pakai (2 jam = 2,00 kWh). Data disiapkan dengan createQuietly()
 * supaya observer tidak ikut memanggil periksa(), kecuali di dua test observer di bagian bawah.
 */
class DeteksiLonjakanServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AlatListrik $kipas;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('id');
        Carbon::setTestNow('2026-10-08 10:00:00');
        Notification::fake();
        $this->user = User::factory()->create();
        $this->kipas = $this->alat('Kipas');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_rasio_1_60_tingkat_sedang(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 3.2);

        $peringatan = $this->service()->periksa($this->user, Carbon::parse('2026-10-08'));

        // 3,20 ÷ 2,00 = 1,60 > 1,5 dan < 2,0
        $this->assertSame('1.60', $peringatan->rasio);
        $this->assertSame(PeringatanLonjakan::TINGKAT_SEDANG, $peringatan->tingkat);
        $this->assertSame('3.20', $peringatan->kwh_tanggal);
        $this->assertSame('2.00', $peringatan->kwh_rata_rata);
        $this->assertTrue($peringatan->tanggal->isSameDay('2026-10-08'));
    }

    public function test_rasio_2_20_tingkat_tinggi(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 4.4);

        $peringatan = $this->service()->periksa($this->user, Carbon::parse('2026-10-08'));

        $this->assertSame('2.20', $peringatan->rasio);
        $this->assertSame(PeringatanLonjakan::TINGKAT_TINGGI, $peringatan->tingkat);
    }

    public function test_rasio_1_45_tidak_melonjak(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 2.9);

        $this->assertNull($this->service()->periksa($this->user, Carbon::parse('2026-10-08')));
        $this->assertDatabaseCount('peringatan_lonjakan', 0);
        Notification::assertNothingSent();
    }

    public function test_hanya_6_hari_tercatat_tidak_dideteksi(): void
    {
        $this->tujuhHari(2.0, kecuali: '2026-10-04');
        $this->catat($this->kipas, '2026-10-08', 5.0);

        $this->assertNull($this->service()->periksa($this->user, Carbon::parse('2026-10-08')));
        $this->assertDatabaseCount('peringatan_lonjakan', 0);
    }

    public function test_data_diperbaiki_menghapus_peringatan(): void
    {
        $this->tujuhHari(2.0);
        $catatan = $this->catat($this->kipas, '2026-10-08', 3.2);
        $this->assertNotNull($this->service()->periksa($this->user, Carbon::parse('2026-10-08')));

        // 2,50 ÷ 2,00 = 1,25 ≤ 1,5
        $catatan->updateQuietly(['jam_pakai' => 2.5]);

        $this->assertNull($this->service()->periksa($this->user, Carbon::parse('2026-10-08')));
        $this->assertDatabaseCount('peringatan_lonjakan', 0);
    }

    public function test_data_7_hari_berkurang_menghapus_peringatan(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 3.2);
        $this->assertNotNull($this->service()->periksa($this->user, Carbon::parse('2026-10-08')));

        PemakaianHarian::query()->whereDate('tanggal', '2026-10-04')->delete();

        $this->assertNull($this->service()->periksa($this->user, Carbon::parse('2026-10-08')));
        $this->assertDatabaseCount('peringatan_lonjakan', 0);
    }

    public function test_notifikasi_hanya_sekali_dan_baris_tetap_satu(): void
    {
        $this->tujuhHari(2.0);
        $catatan = $this->catat($this->kipas, '2026-10-08', 3.2);

        $pertama = $this->service()->periksa($this->user, Carbon::parse('2026-10-08'));
        $pertama->update(['dicek_pada' => now()]);

        // Data berubah tapi tetap melonjak (4,40 → tinggi): baris yang sama diperbarui, tanpa notifikasi baru
        $catatan->updateQuietly(['jam_pakai' => 4.4]);
        $kedua = $this->service()->periksa($this->user, Carbon::parse('2026-10-08'));

        $this->assertSame($pertama->id, $kedua->id);
        $this->assertSame(PeringatanLonjakan::TINGKAT_TINGGI, $kedua->tingkat);
        $this->assertNotNull($kedua->refresh()->dicek_pada, 'Tanda sudah dicek tidak boleh hilang saat diperbarui');
        $this->assertDatabaseCount('peringatan_lonjakan', 1);
        Notification::assertSentToTimes($this->user, LonjakanPemakaianNotification::class, 1);
    }

    public function test_alat_penyumbang_kenaikan_terbesar(): void
    {
        $setrika = $this->alat('Setrika');
        foreach (range(1, 7) as $tgl) {
            $this->catat($this->kipas, sprintf('2026-10-%02d', $tgl), 1.0);
            $this->catat($setrika, sprintf('2026-10-%02d', $tgl), 1.0);
        }
        // Kipas naik 0,2; Setrika naik 1,0 → total 3,20 (rasio 1,60)
        $this->catat($this->kipas, '2026-10-08', 1.2);
        $this->catat($setrika, '2026-10-08', 2.0);

        $peringatan = $this->service()->periksa($this->user, Carbon::parse('2026-10-08'));

        $this->assertSame($setrika->id, $peringatan->alat_listrik_id);
    }

    public function test_isi_notifikasi(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 3.2);

        $this->service()->periksa($this->user, Carbon::parse('2026-10-08'));

        Notification::assertSentTo($this->user, LonjakanPemakaianNotification::class, function (LonjakanPemakaianNotification $n) {
            return $n->jenis() === 'lonjakan'
                && $n->judul() === 'Pemakaian listrik melonjak'
                && $n->pesan() === 'Pemakaian 08 Okt 2026 sebesar 3,20 kWh, 1,6× rata-rata biasanya. Alat dengan kenaikan terbesar: Kipas.'
                && $n->url() === route('lonjakan.index')
                && $n->kirimEmail($this->user) === false;
        });
        // firstOrNew untuk membaca pengingat_email: baris pengaturan tidak dibuat
        $this->assertDatabaseCount('pengaturan_pengguna', 0);
    }

    public function test_email_mengikuti_pengingat_email(): void
    {
        PengaturanPengguna::factory()->for($this->user)->create(['pengingat_email' => true]);
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 3.2);

        $this->service()->periksa($this->user, Carbon::parse('2026-10-08'));

        Notification::assertSentTo($this->user, LonjakanPemakaianNotification::class,
            fn (LonjakanPemakaianNotification $n) => $n->via($this->user) === ['database', 'mail']);
    }

    public function test_tanggal_bawaan_hari_ini(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 3.2);

        $peringatan = $this->service()->periksa($this->user);

        $this->assertTrue($peringatan->tanggal->isSameDay(today()));
    }

    public function test_data_user_lain_tidak_dihitung(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 2.0);
        $lain = User::factory()->create();
        $this->catat(AlatListrik::factory()->for($lain)->createQuietly(['daya_watt' => 1000, 'jumlah' => 1]), '2026-10-08', 10);

        $this->assertNull($this->service()->periksa($this->user, Carbon::parse('2026-10-08')));
        $this->assertNull($this->service()->periksa($lain, Carbon::parse('2026-10-08'))); // lain tidak punya 7 hari data
    }

    public function test_kartu_beranda_peringatan_terbaru_yang_belum_dicek(): void
    {
        $this->assertNull($this->service()->kartuBeranda($this->user));

        $lama = PeringatanLonjakan::factory()->for($this->user)->createQuietly(['tanggal' => '2026-10-03']);
        $baru = PeringatanLonjakan::factory()->for($this->user)->sudahDicek()->createQuietly(['tanggal' => '2026-10-06']);
        PeringatanLonjakan::factory()->createQuietly(['tanggal' => '2026-10-07']); // milik user lain

        $this->assertSame($lama->id, $this->service()->kartuBeranda($this->user)->id);

        $lama->update(['dicek_pada' => now()]);
        $this->assertNull($this->service()->kartuBeranda($this->user));
        $this->assertNotNull($baru->dicek_pada);
    }

    public function test_deteksi_aktif_kalau_7_hari_sebelum_hari_ini_tercatat(): void
    {
        $this->assertFalse($this->service()->deteksiAktif($this->user));

        $this->tujuhHari(2.0, kecuali: '2026-10-07');
        $this->assertFalse($this->service()->deteksiAktif($this->user));

        $this->catat($this->kipas, '2026-10-07', 2.0);
        $this->assertTrue($this->service()->deteksiAktif($this->user));
    }

    public function test_grafik_30_hari_tanggal_kosong_null(): void
    {
        $this->assertSame(['labels' => [], 'data' => []], $this->service()->grafik30Hari($this->user));

        $this->catat($this->kipas, '2026-10-08', 3.2);
        $this->catat($this->kipas, '2026-09-09', 1.0);

        $grafik = $this->service()->grafik30Hari($this->user);

        $this->assertCount(30, $grafik['labels']);
        $this->assertSame('09 Sep', $grafik['labels'][0]);
        $this->assertSame('08 Okt', $grafik['labels'][29]);
        $this->assertEqualsWithDelta(1.0, $grafik['data'][0], 0.001);
        $this->assertNull($grafik['data'][1]);
        $this->assertEqualsWithDelta(3.2, $grafik['data'][29], 0.001);
    }

    // ---- Observer: dipicu oleh penyimpanan model biasa (tanpa createQuietly) ----

    public function test_observer_pemakaian_harian_memakai_data_akhir_setelah_transaksi(): void
    {
        $this->tujuhHari(2.0);
        $setrika = $this->alat('Setrika');

        DB::transaction(function () use ($setrika) {
            // Baris pertama saja = 1,60 kWh (rasio 0,8); baru melonjak setelah baris kedua (3,20 → 1,6)
            PemakaianHarian::factory()->for($this->kipas, 'alatListrik')->create(['tanggal' => '2026-10-08', 'jam_pakai' => 1.6]);
            Notification::assertNothingSent();
            PemakaianHarian::factory()->for($setrika, 'alatListrik')->create(['tanggal' => '2026-10-08', 'jam_pakai' => 1.6]);
        });

        $peringatan = $this->user->peringatanLonjakan()->sole();
        $this->assertSame('3.20', $peringatan->kwh_tanggal);
        Notification::assertSentToTimes($this->user, LonjakanPemakaianNotification::class, 1);
    }

    public function test_observer_sisa_kwh_memeriksa_hari_ini(): void
    {
        $this->tujuhHari(2.0);
        $this->catat($this->kipas, '2026-10-08', 3.2);

        SisaKwh::factory()->for($this->user)->create(['sisa_kwh' => 50, 'dicatat_pada' => now()]);

        $this->assertTrue($this->user->peringatanLonjakan()->sole()->tanggal->isSameDay(today()));
    }

    private function service(): DeteksiLonjakanService
    {
        return app(DeteksiLonjakanService::class);
    }

    private function alat(string $nama): AlatListrik
    {
        return AlatListrik::factory()->for($this->user)->createQuietly(['nama_alat' => $nama, 'daya_watt' => 1000, 'jumlah' => 1]);
    }

    private function catat(AlatListrik $alat, string $tanggal, float $jam): PemakaianHarian
    {
        return PemakaianHarian::factory()->for($alat, 'alatListrik')->createQuietly(['tanggal' => $tanggal, 'jam_pakai' => $jam]);
    }

    /** Kipas 1–7 Okt 2026 dengan kWh yang sama setiap hari; $kecuali = tanggal yang dilewati. */
    private function tujuhHari(float $kwh, ?string $kecuali = null): void
    {
        foreach (range(1, 7) as $tgl) {
            $tanggal = sprintf('2026-10-%02d', $tgl);
            if ($tanggal !== $kecuali) {
                $this->catat($this->kipas, $tanggal, $kwh);
            }
        }
    }
}
