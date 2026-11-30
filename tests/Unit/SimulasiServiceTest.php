<?php

namespace Tests\Unit;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\ProfilKost;
use App\Models\User;
use App\Services\SimulasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Contoh angka dari docs/pbi/PBI-16-simulasi-pemakaian.md (data PBI-03, Okt 2026 = 31 hari, tarif 1.444,70).
 * Kipas 45 W: 8 jam (1 Okt) + 6 jam (2 Okt) → rata 7 jam. Rice cooker 350 W: 1 jam (1 Okt) → rata 0,5 jam.
 */
class SimulasiServiceTest extends TestCase
{
    use RefreshDatabase;

    private SimulasiService $service;

    private User $user;

    private AlatListrik $kipas;

    private AlatListrik $riceCooker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(SimulasiService::class);
        $this->user = User::factory()->create();
        ProfilKost::factory()->for($this->user)->create(['tarif_per_kwh' => 1444.70]);

        $this->kipas = $this->buatAlat('Kipas', 45);
        $this->riceCooker = $this->buatAlat('Rice cooker', 350);

        $this->catat($this->kipas, '2026-10-01', 8);
        $this->catat($this->kipas, '2026-10-02', 6);
        $this->catat($this->riceCooker, '2026-10-01', 1);
    }

    public function test_kipas_kurangi_dua_jam_sesuai_contoh(): void
    {
        $hasil = $this->service->hitung($this->user, $this->kipas, 2, 2026, 10);

        $this->assertTrue($hasil->adaData);
        $this->assertSame('Kipas', $hasil->namaAlat);
        $this->assertEqualsWithDelta(7, $hasil->rataJamSekarang, 0.0001);
        $this->assertEqualsWithDelta(5, $hasil->jamSesudah, 0.0001);
        // 45 × 7 ÷ 1000 × 31 = 9,765 → 45 × 5 ÷ 1000 × 31 = 6,975
        $this->assertEqualsWithDelta(9.765, $hasil->kwhSebelum, 0.0001);
        $this->assertEqualsWithDelta(6.975, $hasil->kwhSesudah, 0.0001);
        $this->assertEqualsWithDelta(2.79, $hasil->kwhHemat, 0.0001);
        // round(9,765 × 1.444,70) = 14.107; round(6,975 × 1.444,70) = 10.077
        $this->assertSame(14107, $hasil->biayaSebelum);
        $this->assertSame(10077, $hasil->biayaSesudah);
        $this->assertSame(4030, $hasil->biayaHemat);
    }

    public function test_jam_sesudah_tidak_pernah_negatif(): void
    {
        // Rata 0,5 jam dikurangi 2 jam → 0, bukan -1,5. Hemat = seluruh 5,425 kWh.
        $hasil = $this->service->hitung($this->user, $this->riceCooker, 2, 2026, 10);

        $this->assertEqualsWithDelta(0.5, $hasil->rataJamSekarang, 0.0001);
        $this->assertSame(0.0, $hasil->jamSesudah);
        $this->assertEqualsWithDelta(5.425, $hasil->kwhSebelum, 0.0001);
        $this->assertEqualsWithDelta(0, $hasil->kwhSesudah, 0.0001);
        $this->assertEqualsWithDelta(5.425, $hasil->kwhHemat, 0.0001);
        $this->assertSame(0, $hasil->biayaSesudah);
    }

    public function test_kurangi_nol_jam_hemat_nol(): void
    {
        $hasil = $this->service->hitung($this->user, $this->kipas, 0, 2026, 10);

        $this->assertEqualsWithDelta(7, $hasil->jamSesudah, 0.0001);
        $this->assertEqualsWithDelta(0, $hasil->kwhHemat, 0.0001);
        $this->assertSame(0, $hasil->biayaHemat);
    }

    public function test_alat_tanpa_catatan_bulan_ini_tidak_ada_data(): void
    {
        $setrika = $this->buatAlat('Setrika', 350);

        $hasil = $this->service->hitung($this->user, $setrika, 2, 2026, 10);

        $this->assertFalse($hasil->adaData);
        $this->assertSame('Setrika', $hasil->namaAlat);
        $this->assertSame(0.0, $hasil->kwhSebelum);
        $this->assertSame(0.0, $hasil->kwhHemat);
    }

    public function test_bulan_lain_tanpa_catatan_tidak_ada_data(): void
    {
        // Kipas punya catatan Oktober, tapi tidak di September
        $hasil = $this->service->hitung($this->user, $this->kipas, 2, 2026, 9);

        $this->assertFalse($hasil->adaData);
    }

    public function test_tanpa_tarif_biaya_null(): void
    {
        $this->user->profilKost()->delete();

        $hasil = $this->service->hitung($this->user->fresh(), $this->kipas, 2, 2026, 10);

        $this->assertTrue($hasil->adaData);
        $this->assertEqualsWithDelta(2.79, $hasil->kwhHemat, 0.0001); // kWh tetap terhitung
        $this->assertNull($hasil->biayaSebelum);
        $this->assertNull($hasil->biayaSesudah);
        $this->assertNull($hasil->biayaHemat);
    }

    private function buatAlat(string $nama, int $daya): AlatListrik
    {
        return AlatListrik::factory()->for($this->user)->create([
            'nama_alat' => $nama,
            'daya_watt' => $daya,
            'jumlah' => 1,
        ]);
    }

    private function catat(AlatListrik $alat, string $tanggal, float $jam): void
    {
        PemakaianHarian::factory()->create([
            'alat_listrik_id' => $alat->id,
            'tanggal' => $tanggal,
            'jam_pakai' => $jam,
        ]);
    }
}
