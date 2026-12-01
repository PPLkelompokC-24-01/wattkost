<?php

namespace Tests\Feature;

use App\Models\PengaturanPengguna;
use App\Models\SisaKwh;
use App\Models\User;
use App\Notifications\PengingatTokenNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * PBI 09 — Pengingat Token (halaman pengaturan, pemicu observer & Beranda, kartu Beranda).
 * "Sekarang" = Rabu 21 Okt 2026 08:00. Notifikasi asli (channel database), bukan Notification::fake(),
 * supaya isi toArray() ikut teruji lewat tabel notifications.
 */
class PengingatTokenTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('id');
        Carbon::setTestNow('2026-10-21 08:00:00');
        $this->withoutVite();
        $this->penghuni = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('pengingat.index'))->assertRedirect(route('login'));
        $this->put(route('pengingat.update'), ['pengingat_batas_hari' => 5])->assertRedirect(route('login'));
    }

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $respons = $this->actingAs($this->penghuni)->get(route('pengingat.index'));

        // Nilai bawaan: aktif, 3 hari, email mati
        $respons->assertOk()
            ->assertViewIs('pengingat.index')
            ->assertSee('Pengaturan Pengingat')
            ->assertSee('name="pengingat_batas_hari" value="3"', false)
            ->assertSee('Belum ada pengingat');
        $this->assertMatchesRegularExpression('/name="pengingat_aktif" value="1"\s+checked/', $respons->getContent());
        $this->assertDoesNotMatchRegularExpression('/name="pengingat_email" value="1"\s+checked/', $respons->getContent());
        // Hidden "0" harus ada SEBELUM toggle/checkbox, supaya tidak dicentang = false (nilai terakhir yang menang)
        $this->assertMatchesRegularExpression('/type="hidden" name="pengingat_aktif" value="0".*name="pengingat_aktif" value="1"/s', $respons->getContent());
        $this->assertMatchesRegularExpression('/type="hidden" name="pengingat_email" value="0".*name="pengingat_email" value="1"/s', $respons->getContent());

        // Membuka halaman tidak menyimpan apa pun
        $this->assertDatabaseCount('pengaturan_pengguna', 0);
    }

    public function test_riwayat_hanya_pengingat_milik_sendiri(): void
    {
        $this->notifikasi($this->penghuni, 'pengingat_token', 'Token diperkirakan habis dalam 3 hari (lama).', dibaca: true);
        $this->travel(1)->days();
        $this->notifikasi($this->penghuni, 'pengingat_token', 'Token diperkirakan habis dalam 2 hari (baru).');
        $this->notifikasi($this->penghuni, 'lonjakan', 'Pemakaian melonjak kemarin.');
        $this->notifikasi(User::factory()->create(), 'pengingat_token', 'Pengingat milik orang lain.');

        $this->actingAs($this->penghuni)->get(route('pengingat.index'))
            ->assertOk()
            ->assertSeeInOrder(['22 Okt 2026', 'dalam 2 hari (baru)', 'Baru', '21 Okt 2026', 'dalam 3 hari (lama)', 'Dibaca'])
            ->assertDontSee('Pemakaian melonjak kemarin.')
            ->assertDontSee('Pengingat milik orang lain.')
            ->assertDontSee('Belum ada pengingat');
    }

    public function test_simpan_pengaturan_valid(): void
    {
        $this->actingAs($this->penghuni)
            ->put(route('pengingat.update'), ['pengingat_aktif' => '1', 'pengingat_batas_hari' => '7', 'pengingat_email' => '1'])
            ->assertRedirect(route('pengingat.index'))
            ->assertSessionHas('sukses', 'Pengaturan pengingat disimpan.');

        $this->assertDatabaseHas('pengaturan_pengguna', [
            'user_id' => $this->penghuni->id, 'pengingat_aktif' => true, 'pengingat_batas_hari' => 7, 'pengingat_email' => true,
        ]);

        $respons = $this->actingAs($this->penghuni->refresh())->get(route('pengingat.index'));
        $respons->assertSee('name="pengingat_batas_hari" value="7"', false);
        $this->assertMatchesRegularExpression('/name="pengingat_email" value="1"\s+checked/', $respons->getContent());
    }

    public function test_mematikan_pengingat_dan_email_menyimpan_false(): void
    {
        PengaturanPengguna::factory()->for($this->penghuni)->create(['pengingat_aktif' => true, 'pengingat_email' => true]);

        // Toggle & checkbox tidak dicentang → hanya hidden "0" yang terkirim
        $this->actingAs($this->penghuni)
            ->put(route('pengingat.update'), ['pengingat_aktif' => '0', 'pengingat_batas_hari' => '5', 'pengingat_email' => '0'])
            ->assertSessionHasNoErrors();

        $pengaturan = $this->penghuni->pengaturanPengguna()->first();
        $this->assertFalse($pengaturan->pengingat_aktif);
        $this->assertFalse($pengaturan->pengingat_email);
        $this->assertSame(5, $pengaturan->pengingat_batas_hari);
        $this->assertDatabaseCount('pengaturan_pengguna', 1);
    }

    public function test_batas_hari_tidak_valid_ditolak(): void
    {
        PengaturanPengguna::factory()->for($this->penghuni)->create(['pengingat_batas_hari' => 4]);

        foreach (['0', '15', ''] as $batas) {
            $this->actingAs($this->penghuni)->from(route('pengingat.index'))
                ->put(route('pengingat.update'), ['pengingat_aktif' => '1', 'pengingat_batas_hari' => $batas, 'pengingat_email' => '0'])
                ->assertRedirect(route('pengingat.index'))
                ->assertSessionHasErrors('pengingat_batas_hari');
        }

        $this->assertSame(4, $this->penghuni->pengaturanPengguna()->first()->pengingat_batas_hari);
    }

    public function test_simpan_sisa_kwh_memicu_pengingat(): void
    {
        // 9 kWh, rata bawaan 3,0 → 3 hari ≤ 3
        $this->actingAs($this->penghuni)->post(route('meteran.store'), ['sisa_kwh' => '9'])
            ->assertSessionHasNoErrors();

        $notifikasi = $this->penghuni->notifications()->sole();
        $this->assertSame(PengingatTokenNotification::class, $notifikasi->type);
        $this->assertSame([
            'jenis' => 'pengingat_token',
            'judul' => 'Token hampir habis',
            'pesan' => 'Token diperkirakan habis dalam 3 hari (Sabtu, 24 Okt 2026). Segera beli token.',
            'url' => route('analisis.prediksi'),
        ], $notifikasi->data);
    }

    public function test_pengingat_tidak_dikirim_dua_kali_dalam_satu_siklus(): void
    {
        $this->actingAs($this->penghuni)->post(route('meteran.store'), ['sisa_kwh' => '9']);
        $this->travel(1)->hours();
        // 8 kWh → 2,67 hari, masih ≤ 3, tapi belum ada pembelian token baru
        $this->actingAs($this->penghuni)->post(route('meteran.store'), ['sisa_kwh' => '8'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $this->penghuni->sisaKwh()->count());
        $this->assertSame(1, $this->penghuni->notifications()->count());
    }

    public function test_beranda_memicu_pengingat_sekali_sehari(): void
    {
        // (a) Token aman: 60 kWh ÷ 3,0 = 20 hari → buka Beranda → 0 notifikasi, tapi sudah dicek hari ini
        $this->sisa(60, '2026-10-21 07:00:00');
        $this->actingAs($this->penghuni)->get(route('beranda'))->assertOk();

        $this->assertSame(0, $this->penghuni->notifications()->count());
        $this->assertTrue($this->penghuni->pengaturanPengguna()->first()->pengingat_dicek_pada->isSameDay(today()));

        // (b) Sisa rendah tanpa observer: 3 kWh → 1 hari ≤ 3, tapi Beranda sudah dicek hari ini → tetap 0
        $this->sisa(3, '2026-10-21 08:00:00');
        $this->actingAs($this->penghuni->refresh())->get(route('beranda'))->assertOk();

        $this->assertSame(0, $this->penghuni->notifications()->count());

        // (c) Besok → dicek lagi → 1 notifikasi
        $this->travel(1)->days();
        $this->actingAs($this->penghuni->refresh())->get(route('beranda'))->assertOk();

        $this->assertSame(1, $this->penghuni->notifications()->count());
    }

    public function test_pengaturan_user_lain_tidak_berubah(): void
    {
        $lain = User::factory()->create();
        PengaturanPengguna::factory()->for($lain)->create([
            'pengingat_aktif' => true, 'pengingat_batas_hari' => 10, 'pengingat_email' => true,
        ]);

        $this->actingAs($this->penghuni)
            ->put(route('pengingat.update'), ['pengingat_aktif' => '0', 'pengingat_batas_hari' => '2', 'pengingat_email' => '0']);

        $pengaturanLain = $lain->pengaturanPengguna()->first();
        $this->assertTrue($pengaturanLain->pengingat_aktif);
        $this->assertSame(10, $pengaturanLain->pengingat_batas_hari);
        $this->assertTrue($pengaturanLain->pengingat_email);

        // Halaman menampilkan pengaturan sendiri, bukan milik user lain
        $this->actingAs($this->penghuni->refresh())->get(route('pengingat.index'))
            ->assertSee('name="pengingat_batas_hari" value="2"', false);
    }

    public function test_kartu_beranda_tampil_saat_token_hampir_habis(): void
    {
        $this->sisa(9, '2026-10-21 08:00:00');

        $respons = $this->actingAs($this->penghuni)->get(route('beranda'));

        $respons->assertOk()
            ->assertSee('data-kartu-pengingat', false)
            ->assertSee('Token hampir habis')
            ->assertSee('Token diperkirakan habis dalam 3 hari (Sabtu, 24 Okt 2026). Segera beli token.');
        $html = $respons->getContent();
        $this->assertMatchesRegularExpression($this->polaTautan(route('analisis.prediksi'), 'Lihat prediksi →'), $html);
        $this->assertMatchesRegularExpression($this->polaTautan(route('pengingat.index'), 'Atur pengingat'), $html);
    }

    public function test_kartu_beranda_token_sudah_habis_bertanda_gagal(): void
    {
        $this->sisa(0, '2026-10-21 08:00:00');

        $respons = $this->actingAs($this->penghuni)->get(route('beranda'));

        $respons->assertOk()->assertSee('Token sudah habis');
        $this->assertMatchesRegularExpression('/role="alert"[^>]*data-kartu-pengingat/', $respons->getContent());
    }

    public function test_kartu_beranda_tidak_tampil_saat_tidak_berlaku(): void
    {
        // Belum ada sisa kWh
        $this->actingAs($this->penghuni)->get(route('beranda'))
            ->assertOk()->assertDontSee('data-kartu-pengingat', false);

        // Token aman: 60 kWh → 20 hari
        $this->sisa(60, '2026-10-21 08:00:00');
        $this->actingAs($this->penghuni->refresh())->get(route('beranda'))
            ->assertOk()->assertDontSee('data-kartu-pengingat', false);

        // Hampir habis tapi pengingat dimatikan
        $this->sisa(3, '2026-10-21 08:30:00');
        $this->penghuni->pengaturanPengguna()->update(['pengingat_aktif' => false]);
        $this->actingAs($this->penghuni->refresh())->get(route('beranda'))
            ->assertOk()->assertDontSee('data-kartu-pengingat', false);
    }

    public function test_halaman_prediksi_menautkan_ke_pengingat_token(): void
    {
        // Tombol antarhalaman di x-page-header Prediksi Token (izin Luthfan); tampil juga saat belum ada sisa kWh
        $respons = $this->actingAs($this->penghuni)->get(route('analisis.prediksi'));

        $respons->assertOk();
        $this->assertMatchesRegularExpression($this->polaTautan(route('pengingat.index'), 'Pengingat Token'), $respons->getContent());
    }

    private function sisa(float $kwh, string $dicatatPada): SisaKwh
    {
        return SisaKwh::factory()->for($this->penghuni)->createQuietly(['sisa_kwh' => $kwh, 'dicatat_pada' => $dicatatPada]);
    }

    private function notifikasi(User $pemilik, string $jenis, string $pesan, bool $dibaca = false): void
    {
        $pemilik->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => PengingatTokenNotification::class,
            'data' => ['jenis' => $jenis, 'judul' => 'Judul', 'pesan' => $pesan, 'url' => null],
            'read_at' => $dibaca ? now() : null,
        ]);
    }

    /** Pola regex untuk <a href="$url" ...>$teks</a>. */
    private function polaTautan(string $url, string $teks): string
    {
        return '/<a\s[^>]*href="'.preg_quote($url, '/').'"[^>]*>\s*'.preg_quote($teks, '/').'\s*<\/a>/u';
    }
}
