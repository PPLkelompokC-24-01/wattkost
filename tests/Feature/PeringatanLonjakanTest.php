<?php

namespace Tests\Feature;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\PeringatanLonjakan;
use App\Models\User;
use App\Notifications\LonjakanPemakaianNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * PBI 22 — Peringatan Lonjakan Pemakaian (halaman, tandai dicek, pemicu observer lewat HTTP, kartu Beranda).
 * "Hari ini" = Kamis 8 Okt 2026. Kipas 1.000 W × 1 supaya kWh = jam pakai. Notifikasi asli (channel database).
 */
class PeringatanLonjakanTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    private AlatListrik $kipas;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('id');
        Carbon::setTestNow('2026-10-08 10:00:00');
        $this->withoutVite();
        $this->penghuni = User::factory()->create();
        $this->kipas = AlatListrik::factory()->for($this->penghuni)
            ->createQuietly(['nama_alat' => 'Kipas', 'daya_watt' => 1000, 'jumlah' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $peringatan = PeringatanLonjakan::factory()->for($this->penghuni)->createQuietly();

        $this->get(route('lonjakan.index'))->assertRedirect(route('login'));
        $this->patch(route('lonjakan.cek', $peringatan))->assertRedirect(route('login'));
    }

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $this->tujuhHari(2.0);
        $this->catat('2026-10-08', 3.2);
        PeringatanLonjakan::factory()->for($this->penghuni)->createQuietly([
            'tanggal' => '2026-10-08', 'kwh_tanggal' => 3.2, 'kwh_rata_rata' => 2.0, 'rasio' => 1.6,
            'tingkat' => PeringatanLonjakan::TINGKAT_SEDANG, 'alat_listrik_id' => $this->kipas->id,
        ]);

        $this->actingAs($this->penghuni)->get(route('lonjakan.index'))
            ->assertOk()
            ->assertViewIs('lonjakan.index')
            ->assertSee('Pemakaian 30 Hari')
            ->assertSee('data-chart', false)
            ->assertSeeInOrder(['08 Okt 2026', 'Kipas', '2,00 kWh', '3,20 kWh (1,6×)', 'Sedang', 'Tandai Sudah Dicek'])
            ->assertDontSee('Deteksi lonjakan aktif setelah');
    }

    public function test_info_deteksi_belum_aktif_tanpa_7_hari_data(): void
    {
        $this->actingAs($this->penghuni)->get(route('lonjakan.index'))
            ->assertOk()
            ->assertSee('Deteksi lonjakan aktif setelah ada catatan pemakaian 7 hari berturut-turut.')
            ->assertSee('Belum ada catatan pemakaian dalam 30 hari terakhir.')
            ->assertDontSee('data-chart', false)
            ->assertSee('Belum ada peringatan');
    }

    public function test_simpan_pemakaian_memicu_peringatan(): void
    {
        $this->tujuhHari(2.0);

        $this->actingAs($this->penghuni)
            ->post(route('pemakaian.store'), ['tanggal' => '2026-10-08', 'jam' => [$this->kipas->id => '3.2']])
            ->assertSessionHasNoErrors();

        $peringatan = $this->penghuni->peringatanLonjakan()->sole();
        $this->assertSame('1.60', $peringatan->rasio);
        $this->assertSame(PeringatanLonjakan::TINGKAT_SEDANG, $peringatan->tingkat);

        $notifikasi = $this->penghuni->notifications()->sole();
        $this->assertSame(LonjakanPemakaianNotification::class, $notifikasi->type);
        $this->assertSame('lonjakan', $notifikasi->data['jenis']);
        $this->assertSame(route('lonjakan.index'), $notifikasi->data['url']);
    }

    public function test_data_kurang_dari_7_hari_tidak_memicu(): void
    {
        $this->tujuhHari(2.0, kecuali: '2026-10-04');

        $this->actingAs($this->penghuni)
            ->post(route('pemakaian.store'), ['tanggal' => '2026-10-08', 'jam' => [$this->kipas->id => '5']])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $this->penghuni->peringatanLonjakan()->count());
        $this->assertSame(0, $this->penghuni->notifications()->count());
    }

    public function test_notifikasi_lonjakan_hanya_sekali(): void
    {
        $this->tujuhHari(2.0);

        // Simpan dua kali di tanggal yang sama (ubah jam, tetap melonjak)
        $this->actingAs($this->penghuni)
            ->post(route('pemakaian.store'), ['tanggal' => '2026-10-08', 'jam' => [$this->kipas->id => '3.2']]);
        $this->actingAs($this->penghuni)
            ->post(route('pemakaian.store'), ['tanggal' => '2026-10-08', 'jam' => [$this->kipas->id => '4.4']]);

        $this->assertSame(1, $this->penghuni->peringatanLonjakan()->count());
        $this->assertSame(PeringatanLonjakan::TINGKAT_TINGGI, $this->penghuni->peringatanLonjakan()->sole()->tingkat);
        $this->assertSame(1, $this->penghuni->notifications()->count());
    }

    public function test_tandai_sudah_dicek(): void
    {
        $peringatan = PeringatanLonjakan::factory()->for($this->penghuni)->createQuietly(['tanggal' => '2026-10-08']);

        $this->actingAs($this->penghuni)->from(route('lonjakan.index'))
            ->patch(route('lonjakan.cek', $peringatan))
            ->assertRedirect(route('lonjakan.index'))
            ->assertSessionHas('sukses', 'Peringatan ditandai sudah dicek.');

        $this->assertTrue($peringatan->refresh()->dicek_pada->equalTo(now()));

        $this->actingAs($this->penghuni)->get(route('lonjakan.index'))
            ->assertSee('Sudah dicek')
            ->assertDontSee('Tandai Sudah Dicek');
    }

    public function test_tandai_peringatan_user_lain_403(): void
    {
        $milikLain = PeringatanLonjakan::factory()->createQuietly(['tanggal' => '2026-10-08']);

        $this->actingAs($this->penghuni)->patch(route('lonjakan.cek', $milikLain))->assertForbidden();

        $this->assertNull($milikLain->refresh()->dicek_pada);
    }

    public function test_peringatan_user_lain_tidak_tampil(): void
    {
        $lain = User::factory()->create();
        $alatLain = AlatListrik::factory()->for($lain)->createQuietly(['nama_alat' => 'Setrika milik orang lain']);
        PeringatanLonjakan::factory()->for($lain)->createQuietly(['tanggal' => '2026-10-08', 'alat_listrik_id' => $alatLain->id]);

        $this->actingAs($this->penghuni)->get(route('lonjakan.index'))
            ->assertOk()
            ->assertDontSee('Setrika milik orang lain')
            ->assertSee('Belum ada peringatan');
    }

    public function test_peringatan_dipaginasi_10_terbaru_dulu(): void
    {
        foreach (range(1, 12) as $tgl) {
            PeringatanLonjakan::factory()->for($this->penghuni)->createQuietly(['tanggal' => sprintf('2026-09-%02d', $tgl)]);
        }

        $halaman1 = $this->actingAs($this->penghuni)->get(route('lonjakan.index'));
        $halaman1->assertOk()->assertSee('12 Sep 2026')->assertSee('03 Sep 2026')->assertDontSee('02 Sep 2026');
        $this->assertCount(10, $halaman1->viewData('daftarPeringatan'));

        $this->actingAs($this->penghuni)->get(route('lonjakan.index', ['page' => 2]))
            ->assertOk()->assertSee('02 Sep 2026')->assertSee('01 Sep 2026')->assertDontSee('03 Sep 2026');
    }

    public function test_kartu_beranda_tampil_dan_hilang_setelah_dicek(): void
    {
        $this->actingAs($this->penghuni)->get(route('beranda'))
            ->assertOk()->assertDontSee('data-kartu-lonjakan', false);

        $peringatan = PeringatanLonjakan::factory()->for($this->penghuni)->createQuietly([
            'tanggal' => '2026-10-08', 'kwh_tanggal' => 4.4, 'kwh_rata_rata' => 2.0, 'rasio' => 2.2,
            'tingkat' => PeringatanLonjakan::TINGKAT_TINGGI, 'alat_listrik_id' => $this->kipas->id,
        ]);

        $respons = $this->actingAs($this->penghuni)->get(route('beranda'));
        $respons->assertOk()
            ->assertSee('Pemakaian listrik melonjak.')
            ->assertSee('08 Okt 2026: 4,40 kWh')
            ->assertSee('2,2× rata-rata biasanya.')
            ->assertSee('Alat dengan kenaikan terbesar: Kipas.');
        // Tingkat tinggi → tone gagal (role="alert")
        $this->assertMatchesRegularExpression('/role="alert"[^>]*data-kartu-lonjakan/', $respons->getContent());
        $this->assertMatchesRegularExpression(
            '/<a\s[^>]*href="'.preg_quote(route('lonjakan.index'), '/').'"[^>]*>\s*Lihat peringatan →\s*<\/a>/u',
            $respons->getContent()
        );

        $peringatan->update(['dicek_pada' => now()]);
        $this->actingAs($this->penghuni)->get(route('beranda'))
            ->assertOk()->assertDontSee('data-kartu-lonjakan', false);
    }

    private function catat(string $tanggal, float $jam): void
    {
        PemakaianHarian::factory()->for($this->kipas, 'alatListrik')->createQuietly(['tanggal' => $tanggal, 'jam_pakai' => $jam]);
    }

    /** Kipas 1–7 Okt 2026, kWh sama setiap hari; $kecuali = tanggal yang dilewati. */
    private function tujuhHari(float $kwh, ?string $kecuali = null): void
    {
        foreach (range(1, 7) as $tgl) {
            $tanggal = sprintf('2026-10-%02d', $tgl);
            if ($tanggal !== $kecuali) {
                $this->catat($tanggal, $kwh);
            }
        }
    }
}
