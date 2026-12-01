<?php

namespace Tests\Unit;

use App\Data\EstimasiAlat;
use App\Models\PembelianToken;
use App\Models\ProfilKost;
use App\Models\User;
use App\Services\KonsumsiService;
use App\Services\LaporanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * PBI 14 — contoh angka dari docs/pbi/PBI-14-laporan-bulanan.md. Faktor emisi bawaan 0,87 di-set lewat config().
 * Okt 2026 = data PBI-03: Kipas 9,765 + Lampu LED 3,1 + Rice cooker 5,425 = 18,29 kWh; Sep 2026 = 19,00 kWh.
 * KonsumsiService di-mock (pola JejakKarbonServiceTest); service lain (PBI 4, 6, 17, 18, 24) asli.
 */
class LaporanServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-20 10:00:00');
        config(['wattkost.faktor_emisi_default' => 0.87]);
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_contoh_angka_oktober_2026(): void
    {
        ProfilKost::factory()->for($this->user)->create(['tarif_per_kwh' => 1444.70]);
        $this->beliToken('2026-10-03', 50000);
        $this->beliToken('2026-10-17', 100000);
        $this->beliToken('2026-09-28', 75000); // bulan lain, tidak ikut
        $this->mockEstimasi(['2026-10' => $this->oktober(), '2026-09' => [[1, 'Kipas', 19.0]]]);

        $hasil = $this->service()->bulanan($this->user, 2026, 10);

        $this->assertSame('Oktober 2026', $hasil->periode);
        $this->assertTrue($hasil->adaData);
        $this->assertEqualsWithDelta(18.29, $hasil->totalKwh, 0.001);

        // Bulan lalu 19,00 → (18,29 − 19) ÷ 19 × 100 = −3,737 → −3,7, turun
        $this->assertEqualsWithDelta(19.0, $hasil->kwhBulanLalu, 0.001);
        $this->assertSame(-3.7, $hasil->persenPerubahan);
        $this->assertSame('turun', $hasil->statusPerubahan);

        // 3 alat terboros: Kipas 9,765 · Rice cooker 5,425 · Lampu LED 3,1 (persentase dari total 18,29)
        $this->assertSame(['Kipas', 'Rice cooker', 'Lampu LED'], $hasil->alatTerboros->pluck('namaAlat')->all());
        $this->assertEqualsWithDelta(9.765, $hasil->alatTerboros[0]['kwhPerBulan'], 0.001);
        $this->assertEqualsWithDelta(5.425, $hasil->alatTerboros[1]['kwhPerBulan'], 0.001);
        $this->assertEqualsWithDelta(3.1, $hasil->alatTerboros[2]['kwhPerBulan'], 0.001);
        $this->assertEqualsWithDelta(53.39, $hasil->alatTerboros[0]['persentase'], 0.01);

        // 18,29 × 0,87 = 15,9123 → 15,91
        $this->assertEqualsWithDelta(15.91, $hasil->kgCo2, 0.01);

        // Biaya = Σ round(kWh alat × 1.444,70) = 14.107 + 7.837 + 4.479 = 26.423 (sama dengan PBI 18)
        $this->assertSame(26423, $hasil->totalBiaya);

        // Pembelian token Oktober saja
        $this->assertSame(150000, $hasil->pembelianToken->totalPengeluaran);
        $this->assertSame(2, $hasil->pembelianToken->jumlahTransaksi);

        // Data grafik = semua alat ber-kWh > 0, urutan sama dengan alat terboros
        $this->assertSame(['Kipas', 'Rice cooker', 'Lampu LED'], $hasil->perAlat->pluck('namaAlat')->all());
    }

    public function test_bulan_tanpa_data_ada_data_false(): void
    {
        $this->mockEstimasi(['2026-11' => [], '2026-10' => $this->oktober()]);

        $hasil = $this->service()->bulanan($this->user, 2026, 11);

        $this->assertSame('November 2026', $hasil->periode);
        $this->assertFalse($hasil->adaData);
        $this->assertSame(0.0, $hasil->totalKwh);
        $this->assertTrue($hasil->alatTerboros->isEmpty());
        $this->assertTrue($hasil->perAlat->isEmpty());
    }

    public function test_alat_nol_kwh_tidak_dihitung_ada_data(): void
    {
        $this->mockEstimasi(['2026-11' => [[1, 'Kipas', 0.0]], '2026-10' => []]);

        $hasil = $this->service()->bulanan($this->user, 2026, 11);

        $this->assertFalse($hasil->adaData);
        $this->assertTrue($hasil->alatTerboros->isEmpty());
    }

    public function test_tarif_kosong_total_biaya_null(): void
    {
        $this->mockEstimasi(['2026-10' => $this->oktober(), '2026-09' => []]);

        $hasil = $this->service()->bulanan($this->user, 2026, 10);

        $this->assertTrue($hasil->adaData);
        $this->assertNull($hasil->totalBiaya);
    }

    public function test_bulan_lalu_tanpa_data_tanpa_pembanding(): void
    {
        $this->mockEstimasi(['2026-10' => $this->oktober(), '2026-09' => []]);

        $hasil = $this->service()->bulanan($this->user, 2026, 10);

        $this->assertSame(0.0, $hasil->kwhBulanLalu);
        $this->assertNull($hasil->persenPerubahan);
        $this->assertSame('tanpa_pembanding', $hasil->statusPerubahan);
    }

    public function test_alat_terboros_maksimal_3_persentase_dari_semua_alat(): void
    {
        $this->mockEstimasi([
            '2026-10' => [[1, 'AC', 40.0], [2, 'Kulkas', 30.0], [3, 'Kipas', 20.0], [4, 'Lampu', 10.0]],
            '2026-09' => [],
        ]);

        $hasil = $this->service()->bulanan($this->user, 2026, 10);

        $this->assertSame(['AC', 'Kulkas', 'Kipas'], $hasil->alatTerboros->pluck('namaAlat')->all());
        $this->assertEqualsWithDelta(40.0, $hasil->alatTerboros[0]['persentase'], 0.001); // 40 ÷ 100, bukan ÷ 90
        $this->assertCount(4, $hasil->perAlat);
        $this->assertEqualsWithDelta(100.0, $hasil->totalKwh, 0.001);
    }

    /** @return list<array{int, string, float}> [alatId, nama, kwhPerBulan] */
    private function oktober(): array
    {
        return [[1, 'Kipas', 9.765], [2, 'Lampu LED', 3.1], [3, 'Rice cooker', 5.425]];
    }

    private function beliToken(string $tanggal, int $nominal): void
    {
        PembelianToken::factory()->for($this->user)->create(['tanggal_beli' => $tanggal, 'nominal' => $nominal]);
    }

    /** @param  array<string, list<array{int, string, float}>>  $perBulan  kunci "Y-m" */
    private function mockEstimasi(array $perBulan): void
    {
        $this->mock(KonsumsiService::class, function (MockInterface $mock) use ($perBulan) {
            foreach ($perBulan as $periode => $daftar) {
                [$tahun, $bulan] = array_map('intval', explode('-', $periode));
                $mock->shouldReceive('estimasiBulanan')
                    ->withArgs(fn (User $u, int $t, int $b) => $u->is($this->user) && $t === $tahun && $b === $bulan)
                    ->andReturn($this->estimasi($daftar));
            }
        });
    }

    /**
     * @param  list<array{int, string, float}>  $daftar
     * @return Collection<int, EstimasiAlat>
     */
    private function estimasi(array $daftar): Collection
    {
        return collect($daftar)->map(fn (array $a) => new EstimasiAlat(
            alatId: $a[0], namaAlat: $a[1], kategori: 'Lainnya', dayaWatt: 0, jumlah: 1,
            rataJamPerHari: 0.0, kwhPerHari: $a[2] / 31, kwhPerBulan: $a[2],
        ));
    }

    private function service(): LaporanService
    {
        return app(LaporanService::class);
    }
}
