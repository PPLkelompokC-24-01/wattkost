<?php

namespace Tests\Feature;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\ProfilKost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * PBI 10 Dashboard. Tidak ada simpan, jadi skenario "simpan valid/tidak valid" diganti
 * test_tren_mingguan_dan_bulanan dan test_tren_tidak_dikenal_pakai_harian. "Hari ini" = Jumat 2 Okt 2026.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow('2026-10-02 10:00:00');
        $this->penghuni = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Data PBI-03: 1 Okt = 0,81 kWh, 2 Okt = 0,37 kWh. */
    private function dataPbi03(User $user): void
    {
        $kipas = AlatListrik::factory()->for($user)->create(['nama_alat' => 'Kipas', 'daya_watt' => 45, 'jumlah' => 1]);
        $lampu = AlatListrik::factory()->for($user)->create(['nama_alat' => 'Lampu LED', 'daya_watt' => 10, 'jumlah' => 2]);
        $rice = AlatListrik::factory()->for($user)->create(['nama_alat' => 'Rice cooker', 'daya_watt' => 350, 'jumlah' => 1]);

        foreach ([[$kipas, '2026-10-01', 8], [$lampu, '2026-10-01', 5], [$rice, '2026-10-01', 1], [$kipas, '2026-10-02', 6], [$lampu, '2026-10-02', 5]] as [$alat, $tanggal, $jam]) {
            PemakaianHarian::factory()->for($alat)->create(['user_id' => $user->id, 'tanggal' => $tanggal, 'jam_pakai' => $jam]);
        }
    }

    private function isiTarif(User $user): void
    {
        ProfilKost::factory()->for($user)->create(['tarif_per_kwh' => 1444.70]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $this->dataPbi03($this->penghuni);
        $this->isiTarif($this->penghuni);

        $this->actingAs($this->penghuni)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan pemakaian Oktober 2026')
            ->assertSeeInOrder(['Total kWh', '1,18 kWh', 'Rata-rata kWh/hari', '0,59 kWh', 'Estimasi biaya', 'Rp26.423', 'Perkiraan 1 bulan', 'Persentase penghematan', '—'])
            ->assertSee('href="'.route('analisis.biaya').'"', false)
            ->assertSee('href="'.route('perbandingan.index').'"', false)
            ->assertSee('Tren Pemakaian')
            ->assertSee('Rincian')
            // Rincian terbaru di atas: 02 Okt (Rp535) sebelum 01 Okt (Rp1.170)
            ->assertSeeInOrder(['02 Okt', '0,37 kWh', 'Rp535', '01 Okt', '0,81 kWh', 'Rp1.170'])
            ->assertDontSee('Catat pemakaian harian dulu');
    }

    public function test_tab_harian_aktif_tanpa_query_tren(): void
    {
        $this->dataPbi03($this->penghuni);

        $html = $this->actingAs($this->penghuni)->get(route('dashboard'))->getContent();

        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*Harian\s*</', $html);
    }

    public function test_tanpa_data_tampil_empty_state(): void
    {
        $this->isiTarif($this->penghuni);

        $this->actingAs($this->penghuni)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Total kWh', '0,00 kWh', 'Rata-rata kWh/hari', '0,00 kWh'])
            ->assertSee('Catat pemakaian harian dulu')
            ->assertSee('href="'.route('pemakaian.index').'"', false)
            ->assertDontSee('Tren Pemakaian')
            ->assertDontSee('data-baris-rincian', false);
    }

    public function test_tanpa_tarif_biaya_kosong(): void
    {
        $this->dataPbi03($this->penghuni); // tanpa profil kost (seperti penghuni2 di seeder)

        $html = $this->actingAs($this->penghuni)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Estimasi biaya', '—', 'Isi tarif di Profil Kost'])
            ->assertDontSee('Perkiraan 1 bulan')
            ->getContent();

        // Kartu biaya mengarah ke Profil Kost; kolom biaya rincian "—"
        $this->assertMatchesRegularExpression('/<a\s+href="'.preg_quote(route('profil.show'), '/').'"[^>]*data-kartu="biaya"/', $html);
        $this->assertDoesNotMatchRegularExpression('/Rp\d/', $html);
    }

    public function test_tren_mingguan_dan_bulanan(): void
    {
        $this->dataPbi03($this->penghuni);

        $this->actingAs($this->penghuni)
            ->get(route('dashboard', ['tren' => 'mingguan']))
            ->assertOk()
            ->assertSee('data-tren="mingguan"', false)
            ->assertSee('28 Sep – 04 Okt')
            ->assertSee('<th', false)->assertSee('Minggu');

        $this->actingAs($this->penghuni)
            ->get(route('dashboard', ['tren' => 'bulanan']))
            ->assertOk()
            ->assertSee('data-tren="bulanan"', false)
            ->assertSeeInOrder(['Okt 2026', '1,18 kWh', 'Sep 2026', 'Agt 2026', 'Jul 2026', 'Jun 2026', 'Mei 2026'])
            ->assertDontSee('Apr 2026');
    }

    public function test_tren_tidak_dikenal_pakai_harian(): void
    {
        $this->dataPbi03($this->penghuni);

        $this->actingAs($this->penghuni)
            ->get(route('dashboard', ['tren' => 'tahunan']))
            ->assertOk()
            ->assertSee('data-tren="harian"', false)
            ->assertSee('19 Sep')
            ->assertSee('02 Okt');

        $this->actingAs($this->penghuni)
            ->get('/dashboard?tren[]=mingguan&bulan[]=2026-09')
            ->assertOk()
            ->assertSee('data-tren="harian"', false)
            ->assertSee('Ringkasan pemakaian Oktober 2026');
    }

    public function test_bulan_tidak_valid_atau_masa_depan_pakai_bulan_berjalan(): void
    {
        $this->actingAs($this->penghuni)->get(route('dashboard', ['bulan' => '2026-13']))
            ->assertOk()->assertSee('Ringkasan pemakaian Oktober 2026');
        $this->actingAs($this->penghuni)->get(route('dashboard', ['bulan' => '2026-12']))
            ->assertOk()->assertSee('Ringkasan pemakaian Oktober 2026');
    }

    public function test_bulan_lalu_tanpa_data_oktober(): void
    {
        $this->dataPbi03($this->penghuni);

        // September kosong → A1, walaupun Oktober punya data
        $this->actingAs($this->penghuni)->get(route('dashboard', ['bulan' => '2026-09']))
            ->assertOk()
            ->assertSee('Ringkasan pemakaian September 2026')
            ->assertSee('Catat pemakaian harian dulu');
    }

    public function test_data_user_lain_tidak_ikut(): void
    {
        $this->dataPbi03($this->penghuni);
        $lain = User::factory()->create();
        $this->dataPbi03($lain);
        $this->dataPbi03($lain); // penghuni lain dobel → 2,36 kWh kalau ikut terhitung
        $this->isiTarif($lain);

        $this->actingAs($this->penghuni)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1,18 kWh')
            ->assertDontSee('2,36 kWh')
            ->assertDontSee('3,54 kWh')
            ->assertSeeInOrder(['Estimasi biaya', '—']); // tarif milik user lain tidak dipakai
    }

    public function test_tombol_peringatan_lonjakan_mengikuti_route(): void
    {
        $this->dataPbi03($this->penghuni);

        $halaman = $this->actingAs($this->penghuni)->get(route('dashboard'))
            ->assertSee('Perbandingan Pemakaian')
            ->assertSee('Estimasi Biaya');

        // Selama PBI 22 belum merge: tombol tersembunyi, lalu muncul setelah route didaftarkan (route palsu)
        if (! Route::has('lonjakan.index')) {
            $halaman->assertDontSee('Peringatan Lonjakan');
            Route::get('/lonjakan-uji', fn () => 'ok')->name('lonjakan.index');
            Route::getRoutes()->refreshNameLookups();
        }

        $this->actingAs($this->penghuni)->get(route('dashboard'))
            ->assertSee('Peringatan Lonjakan')
            ->assertSee('href="'.route('lonjakan.index').'"', false);
    }

    public function test_menu_dan_tautan_beranda_mengarah_ke_dashboard(): void
    {
        $this->actingAs($this->penghuni)->get(route('beranda'))
            ->assertOk()
            ->assertSee('href="'.route('dashboard').'"', false);
    }
}
