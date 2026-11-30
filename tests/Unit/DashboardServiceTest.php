<?php

namespace Tests\Unit;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\ProfilKost;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\EstimasiBiayaService;
use App\Services\PerbandinganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * PBI 10. Service asli semua (KonsumsiService, EstimasiBiayaService, PerbandinganService, TarifService
 * sudah di develop); data dibuat lewat factory. "Hari ini" = Jumat 2 Okt 2026.
 */
class DashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AlatListrik $kipas;

    private AlatListrik $lampu;

    private AlatListrik $riceCooker;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-02 10:00:00');
        $this->user = User::factory()->create();
        [$this->kipas, $this->lampu, $this->riceCooker] = $this->alatPbi03($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function service(): DashboardService
    {
        return app(DashboardService::class);
    }

    /** Alat contoh PBI-03: Kipas 45 W ×1, Lampu LED 10 W ×2, Rice cooker 350 W ×1. */
    private function alatPbi03(User $user): array
    {
        return [
            AlatListrik::factory()->for($user)->create(['nama_alat' => 'Kipas', 'daya_watt' => 45, 'jumlah' => 1]),
            AlatListrik::factory()->for($user)->create(['nama_alat' => 'Lampu LED', 'daya_watt' => 10, 'jumlah' => 2]),
            AlatListrik::factory()->for($user)->create(['nama_alat' => 'Rice cooker', 'daya_watt' => 350, 'jumlah' => 1]),
        ];
    }

    private function catat(AlatListrik $alat, string $tanggal, float $jam): void
    {
        PemakaianHarian::factory()->for($alat)->create(['user_id' => $alat->user_id, 'tanggal' => $tanggal, 'jam_pakai' => $jam]);
    }

    /** Data PBI-03: 1 Okt = 0,36 + 0,10 + 0,35 = 0,81 kWh; 2 Okt = 0,27 + 0,10 = 0,37 kWh. */
    private function dataPbi03(): void
    {
        $this->catat($this->kipas, '2026-10-01', 8);
        $this->catat($this->lampu, '2026-10-01', 5);
        $this->catat($this->riceCooker, '2026-10-01', 1);
        $this->catat($this->kipas, '2026-10-02', 6);
        $this->catat($this->lampu, '2026-10-02', 5);
    }

    private function isiTarif(): void
    {
        ProfilKost::factory()->for($this->user)->create(['tarif_per_kwh' => 1444.70]);
    }

    /** Kipas 45 W: 1 jam = 0,045 kWh → $kwh kWh = $kwh ÷ 0,045 jam. */
    private function catatKwh(string $tanggal, float $kwh): void
    {
        $this->catat($this->kipas, $tanggal, $kwh / 0.045);
    }

    public function test_contoh_angka_kartu_pbi_10(): void
    {
        $this->dataPbi03();
        $this->isiTarif();

        $hasil = $this->service()->ringkasan($this->user, 2026, 10, 'harian', Carbon::parse('2026-10-02'));

        // totalKwh = 0,81 + 0,37 = 1,18; hariTercatat = 2; rata = 1,18 ÷ 2 = 0,59
        $this->assertEqualsWithDelta(1.18, $hasil->totalKwh, 0.001);
        $this->assertSame(2, $hasil->hariTercatat);
        $this->assertEqualsWithDelta(0.59, $hasil->rataKwhPerHari, 0.001);
        // September tanpa data → tanpa pembanding (kartu "—")
        $this->assertNull($hasil->persenPerubahan);
        $this->assertSame('tanpa_pembanding', $hasil->statusPerubahan);
    }

    public function test_estimasi_biaya_dari_estimasi_biaya_service(): void
    {
        $this->dataPbi03();
        $this->isiTarif();

        $hasil = $this->service()->ringkasan($this->user, 2026, 10, hariIni: Carbon::parse('2026-10-02'));

        // Σ biaya per alat PBI-18: 14.107 + 4.479 + 7.837 = 26.423 (proyeksi 1 bulan, bukan dihitung ulang di sini)
        $this->assertSame(app(EstimasiBiayaService::class)->estimasiBulanan($this->user, 2026, 10)->totalBiaya, $hasil->estimasiBiaya);
        $this->assertSame(26423, $hasil->estimasiBiaya);
    }

    public function test_tren_harian_14_tanggal_dengan_biaya(): void
    {
        $this->dataPbi03();
        $this->isiTarif();

        $baris = $this->service()->ringkasan($this->user, 2026, 10, 'harian', Carbon::parse('2026-10-02'))->baris;

        $this->assertCount(14, $baris);
        $this->assertSame('19 Sep', $baris->first()['label']);
        $this->assertSame('02 Okt', $baris->last()['label']);

        $perLabel = $baris->keyBy('label');
        // 2 Okt: round(0,37 × 1.444,70) = round(534,54) = 535
        $this->assertEqualsWithDelta(0.37, $perLabel['02 Okt']['kwh'], 0.001);
        $this->assertSame(535, $perLabel['02 Okt']['biaya']);
        // 1 Okt: round(0,81 × 1.444,70) = round(1.170,21) = 1.170
        $this->assertSame(1170, $perLabel['01 Okt']['biaya']);
        // 30 Sep tanpa catatan → 0
        $this->assertSame(0.0, $perLabel['30 Sep']['kwh']);
        $this->assertSame(0, $perLabel['30 Sep']['biaya']);
    }

    public function test_tanpa_profil_biaya_null(): void
    {
        $this->dataPbi03(); // penghuni2 di seeder: punya data, tanpa profil kost

        $hasil = $this->service()->ringkasan($this->user, 2026, 10, 'harian', Carbon::parse('2026-10-02'));

        $this->assertNull($hasil->estimasiBiaya);
        $this->assertTrue($hasil->baris->every(fn (array $b) => $b['biaya'] === null));
    }

    public function test_periode_maksimal_hari_ini(): void
    {
        $this->dataPbi03();
        $this->catatKwh('2026-10-05', 2.0); // sesudah "hari ini" 2 Okt

        $hasil = $this->service()->ringkasan($this->user, 2026, 10, 'harian', Carbon::parse('2026-10-02'));

        $this->assertEqualsWithDelta(1.18, $hasil->totalKwh, 0.001);
        $this->assertSame(2, $hasil->hariTercatat);
        $this->assertSame('02 Okt', $hasil->baris->last()['label']);
    }

    public function test_bulan_lalu_tren_berakhir_di_akhir_bulan_itu(): void
    {
        $this->dataPbi03();
        $this->catatKwh('2026-09-30', 1.5);

        $hasil = $this->service()->ringkasan($this->user, 2026, 9, 'harian', Carbon::parse('2026-10-02'));

        // ASUMSI (menunggu PO): tren ikut bulan terpilih → berakhir 30 Sep, data Oktober tidak ikut
        $this->assertEqualsWithDelta(1.5, $hasil->totalKwh, 0.001);
        $this->assertSame(1, $hasil->hariTercatat);
        $this->assertSame('17 Sep', $hasil->baris->first()['label']);
        $this->assertSame('30 Sep', $hasil->baris->last()['label']);
        $this->assertEqualsWithDelta(1.5, $hasil->baris->sum('kwh'), 0.001);
    }

    public function test_tren_mingguan_batas_senin_minggu(): void
    {
        // 2 Okt 2026 = Jumat → minggu terakhir Senin 28 Sep – Minggu 4 Okt
        $this->catatKwh('2026-09-27', 1.0); // Minggu → minggu 21–27 Sep
        $this->catatKwh('2026-09-28', 2.0); // Senin  → minggu terakhir
        $this->catatKwh('2026-10-02', 0.5); // Jumat  → minggu terakhir
        $this->catatKwh('2026-08-09', 9.0); // Minggu sebelum minggu pertama (10 Agt) → tidak ikut

        $baris = $this->service()->ringkasan($this->user, 2026, 10, 'mingguan', Carbon::parse('2026-10-02'))->baris;

        $this->assertCount(8, $baris);
        $this->assertSame('28 Sep – 04 Okt', $baris->last()['label']);
        $this->assertSame('21 Sep – 27 Sep', $baris[6]['label']);
        $this->assertStringStartsWith('10 ', $baris->first()['label']);
        $this->assertEqualsWithDelta(2.5, $baris->last()['kwh'], 0.001);
        $this->assertEqualsWithDelta(1.0, $baris[6]['kwh'], 0.001);
        $this->assertEqualsWithDelta(3.5, $baris->sum('kwh'), 0.001); // 9,0 tanggal 9 Agt di luar 8 minggu
    }

    public function test_tren_bulanan_6_bulan(): void
    {
        $this->catatKwh('2026-05-15', 3.0); // Mei = bulan pertama
        $this->catatKwh('2026-04-30', 7.0); // April di luar 6 bulan
        $this->catatKwh('2026-09-10', 1.0);
        $this->catatKwh('2026-09-20', 1.0);
        $this->dataPbi03();

        $baris = $this->service()->ringkasan($this->user, 2026, 10, 'bulanan', Carbon::parse('2026-10-02'))->baris;

        $this->assertSame(['Mei 2026', 'Jun 2026', 'Jul 2026', 'Agt 2026', 'Sep 2026', 'Okt 2026'], $baris->pluck('label')->all());
        $this->assertEqualsWithDelta(3.0, $baris[0]['kwh'], 0.001);
        $this->assertEqualsWithDelta(2.0, $baris[4]['kwh'], 0.001);
        $this->assertEqualsWithDelta(1.18, $baris[5]['kwh'], 0.001);
    }

    public function test_bulan_tanpa_data_bernilai_0(): void
    {
        $hasil = $this->service()->ringkasan($this->user, 2026, 10, 'harian', Carbon::parse('2026-10-02'));

        $this->assertSame(0.0, $hasil->totalKwh);
        $this->assertSame(0.0, $hasil->rataKwhPerHari);
        $this->assertSame(0, $hasil->hariTercatat);
        $this->assertCount(14, $hasil->baris);
        $this->assertSame(0.0, $hasil->baris->sum('kwh'));
    }

    public function test_perubahan_sama_dengan_perbandingan_service(): void
    {
        $this->dataPbi03();
        $this->catat($this->kipas, '2026-09-10', 24); // September lebih boros → Oktober turun (hemat)
        $this->catat($this->riceCooker, '2026-09-10', 5);

        $hasil = $this->service()->ringkasan($this->user, 2026, 10, 'harian', Carbon::parse('2026-10-02'));
        $banding = app(PerbandinganService::class)->bandingkan($this->user, 2026, 10);

        $this->assertSame('turun', $hasil->statusPerubahan);
        $this->assertSame($banding->status, $hasil->statusPerubahan);
        $this->assertSame($banding->persen, $hasil->persenPerubahan);
        $this->assertLessThan(0, $hasil->persenPerubahan);
    }

    public function test_tren_tidak_dikenal_pakai_harian(): void
    {
        $hasil = $this->service()->ringkasan($this->user, 2026, 10, 'tahunan', Carbon::parse('2026-10-02'));

        $this->assertSame('harian', $hasil->tren);
        $this->assertCount(14, $hasil->baris);
    }

    public function test_data_user_lain_tidak_ikut(): void
    {
        $this->dataPbi03();
        $lain = User::factory()->create();
        [$kipasLain] = $this->alatPbi03($lain);
        $this->catat($kipasLain, '2026-10-02', 20);

        $hasil = $this->service()->ringkasan($this->user, 2026, 10, 'harian', Carbon::parse('2026-10-02'));

        $this->assertEqualsWithDelta(1.18, $hasil->totalKwh, 0.001);
        $this->assertEqualsWithDelta(0.37, $hasil->baris->last()['kwh'], 0.001);
    }
}
