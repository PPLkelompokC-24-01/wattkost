<?php

namespace Tests\Unit;

use App\Models\GolonganTarif;
use App\Models\ProfilKost;
use App\Models\User;
use App\Services\TarifService;
use Database\Seeders\GolonganTarifSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PBI 15 (tarif penghuni) + PBI 26 (golongan tarif dari tabel). */
class TarifServiceTest extends TestCase
{
    use RefreshDatabase;

    private TarifService $service;

    protected function setUp(): void
    {
        parent::setUp();

        // PBI 26: daftar golongan dibaca dari tabel, isinya = 6 golongan dari config lama.
        $this->seed(GolonganTarifSeeder::class);
        $this->service = new TarifService;
    }

    private function golongan(string $nama): GolonganTarif
    {
        return GolonganTarif::where('nama', $nama)->firstOrFail();
    }

    public function test_tarif_per_kwh_diambil_dari_profil_kost_user(): void
    {
        $user = User::factory()->create();
        ProfilKost::factory()->for($user)->create(['golongan_tarif' => 'R-1/TR 1.300 VA', 'tarif_per_kwh' => 1444.70]);

        $tarif = $this->service->tarifPerKwh($user);

        $this->assertIsFloat($tarif);   // kolom decimal dibaca sebagai string "1444.70", harus jadi float
        $this->assertSame(1444.7, $tarif);
    }

    public function test_tarif_per_kwh_null_kalau_belum_ada_profil(): void
    {
        $user = User::factory()->create();
        ProfilKost::factory()->create(['tarif_per_kwh' => 605.00]); // profil milik user lain tidak ikut terbaca

        $this->assertNull($this->service->tarifPerKwh($user));
    }

    public function test_daftar_golongan_lengkap_dengan_kunci_bertitik(): void
    {
        $daftar = $this->service->daftarGolongan();

        $this->assertCount(6, $daftar);
        $this->assertSame([
            'R-1/TR 450 VA (subsidi)',
            'R-1/TR 900 VA (subsidi)',
            'R-1/TR 900 VA-RTM',
            'R-1/TR 1.300 VA',
            'R-1/TR 2.200 VA',
            'R-2/TR 3.500–5.500 VA',
        ], array_keys($daftar));
        $this->assertSame(['daya_va' => 1300, 'tarif' => 1444.70], $daftar['R-1/TR 1.300 VA']);
    }

    public function test_daftar_golongan_dari_tabel_sama_persis_dengan_config_lama(): void
    {
        // Bentuk & urutan array harus identik dengan versi Sprint 1 supaya form Profil Kost (PBI 15) tetap jalan.
        $this->assertSame(config('wattkost.golongan_tarif'), $this->service->daftarGolongan());
    }

    public function test_daftar_golongan_mengikuti_isi_tabel(): void
    {
        GolonganTarif::factory()->create(['nama' => 'Uji 7.700 VA', 'daya_va' => 7700, 'tarif_per_kwh' => 1699.53]);
        $this->golongan('R-1/TR 450 VA (subsidi)')->delete();

        $daftar = $this->service->daftarGolongan();

        $this->assertCount(6, $daftar);
        $this->assertArrayNotHasKey('R-1/TR 450 VA (subsidi)', $daftar);
        $this->assertSame('Uji 7.700 VA', array_key_last($daftar)); // daya terbesar di akhir
        $this->assertSame(['daya_va' => 7700, 'tarif' => 1699.53], $daftar['Uji 7.700 VA']);
    }

    public function test_jumlah_pemakai_menghitung_profil_dengan_nama_golongan(): void
    {
        ProfilKost::factory()->count(3)->create(['golongan_tarif' => 'R-1/TR 1.300 VA']);
        ProfilKost::factory()->create(['golongan_tarif' => 'R-1/TR 2.200 VA']);
        ProfilKost::factory()->create(['golongan_tarif' => null]);

        $this->assertSame(3, $this->service->jumlahPemakai($this->golongan('R-1/TR 1.300 VA')));
        $this->assertSame(1, $this->service->jumlahPemakai($this->golongan('R-1/TR 2.200 VA')));
        $this->assertSame(0, $this->service->jumlahPemakai($this->golongan('R-2/TR 3.500–5.500 VA')));
    }

    public function test_ubah_tarif_memperbarui_tarif_profil_pemakai(): void
    {
        $penghuni1 = User::factory()->create();
        ProfilKost::factory()->for($penghuni1)->create(['golongan_tarif' => 'R-1/TR 1.300 VA', 'tarif_per_kwh' => 1444.70, 'daya_va' => 1300]);
        $lain = ProfilKost::factory()->create(['golongan_tarif' => 'R-1/TR 2.200 VA', 'tarif_per_kwh' => 1444.70]);

        $golongan = $this->golongan('R-1/TR 1.300 VA');
        $this->service->perbaruiGolongan($golongan, [
            'nama' => 'R-1/TR 1.300 VA', 'daya_va' => 1300, 'tarif_per_kwh' => 1500.00, 'subsidi' => false,
        ]);

        // 1.444,70 → 1.500,00. Estimasi Kipas Okt 2026 9,765 kWh × 1.500 = 14.647,5 → Rp14.648
        $this->assertSame(1500.0, $this->service->tarifPerKwh($penghuni1->fresh()));
        $this->assertSame(14648.0, round(9.765 * $this->service->tarifPerKwh($penghuni1->fresh())));
        $this->assertSame('1444.70', $lain->fresh()->tarif_per_kwh); // golongan lain tidak tersentuh
        $this->assertSame('1500.00', $golongan->fresh()->tarif_per_kwh);
    }

    public function test_ubah_nama_memperbarui_golongan_profil_pemakai(): void
    {
        $profil = ProfilKost::factory()->create(['golongan_tarif' => 'R-1/TR 1.300 VA', 'tarif_per_kwh' => 1444.70]);

        $this->service->perbaruiGolongan($this->golongan('R-1/TR 1.300 VA'), [
            'nama' => 'R-1/TR 1.300 VA (baru)', 'daya_va' => 1300, 'tarif_per_kwh' => 1444.70, 'subsidi' => false,
        ]);

        $this->assertSame('R-1/TR 1.300 VA (baru)', $profil->fresh()->golongan_tarif);
        $this->assertSame('1444.70', $profil->fresh()->tarif_per_kwh);
        $this->assertArrayHasKey('R-1/TR 1.300 VA (baru)', $this->service->daftarGolongan());
    }

    public function test_ubah_daya_golongan_tidak_mengubah_daya_profil(): void
    {
        // Daya profil bisa diisi sendiri oleh penghuni (R-2 mencakup 3.500–5.500 VA), jadi tidak disinkronkan.
        $profil = ProfilKost::factory()->create(['golongan_tarif' => 'R-2/TR 3.500–5.500 VA', 'daya_va' => 4400, 'tarif_per_kwh' => 1699.53]);

        $this->service->perbaruiGolongan($this->golongan('R-2/TR 3.500–5.500 VA'), [
            'nama' => 'R-2/TR 3.500–5.500 VA', 'daya_va' => 5500, 'tarif_per_kwh' => 1699.53, 'subsidi' => false,
        ]);

        $this->assertSame(4400, $profil->fresh()->daya_va);
    }
}
