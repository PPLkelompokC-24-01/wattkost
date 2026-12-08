<?php

namespace Tests\Unit;

use App\Data\Rekomendasi;
use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\ProfilKost;
use App\Models\RekomendasiDitandai;
use App\Models\TipsHemat;
use App\Models\User;
use App\Services\RekomendasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Contoh angka dari docs/pbi/PBI-12-rekomendasi-hemat.md (data PBI-03, Okt 2026 = 31 hari, tarif 1.444,70).
 * 2 hari tercatat: Kipas 8 + 6 jam → rata 7. Rice cooker 1 jam → rata 0,5. Lampu 5 + 5 jam → rata 5.
 */
class RekomendasiServiceTest extends TestCase
{
    use RefreshDatabase;

    private RekomendasiService $service;

    private User $user;

    private AlatListrik $kipas;

    private AlatListrik $riceCooker;

    private AlatListrik $lampu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(RekomendasiService::class);
        $this->user = User::factory()->create();
    }

    public function test_potensi_hemat_dan_urutan_sesuai_contoh(): void
    {
        $this->siapkanContoh();
        $this->isiTarif();
        $this->buatTips('Tips pendingin', 'Pendingin');
        $this->buatTips('Tips dapur', 'Dapur');
        $this->buatTips('Tips lampu', 'Penerangan');

        $hasil = $this->daftar();

        $this->assertSame(['Kipas', 'Rice cooker', 'Lampu LED'], $hasil->pluck('namaAlat')->all());
        $this->assertSame(['Tips pendingin', 'Tips dapur', 'Tips lampu'], $hasil->pluck('judul')->all());

        // Kipas: rata 7 jam → dikurangi 1 jam: 45 × 1 × 1 ÷ 1000 × 31 = 1,395; × 1.444,70 = 2.015,36
        $this->assertEqualsWithDelta(1.395, $hasil[0]->kwhHematPerBulan, 0.0001);
        $this->assertSame(2015, $hasil[0]->rupiahHematPerBulan);

        // Rice cooker: rata 0,5 jam (< 1) → seluruh 0,5 jam: 350 × 1 × 0,5 ÷ 1000 × 31 = 5,425; × 1.444,70 = 7.837,4975
        $this->assertEqualsWithDelta(5.425, $hasil[1]->kwhHematPerBulan, 0.0001);
        $this->assertSame(7837, $hasil[1]->rupiahHematPerBulan);

        // Lampu: rata 5 jam → dikurangi 1 jam: 10 × 2 × 1 ÷ 1000 × 31 = 0,62; × 1.444,70 = 895,71
        $this->assertEqualsWithDelta(0.62, $hasil[2]->kwhHematPerBulan, 0.0001);
        $this->assertSame(896, $hasil[2]->rupiahHematPerBulan);

        // Dasar keterangan di kartu: rice cooker rata-rata < 1 jam
        $this->assertSame([1.0, 0.5, 1.0], $hasil->pluck('jamDikurangi')->all());
    }

    public function test_maksimal_dua_tips_terbaru_per_alat(): void
    {
        $this->kipas = $this->buatAlat('Kipas', 'Pendingin', 45);
        $this->catat($this->kipas, '2026-10-01', 8);
        // Sengaja tidak urut waktu, supaya urutan id saja tidak cukup
        $this->buatTips('Terbaru', 'Pendingin', '2026-10-03');
        $this->buatTips('Terlama', 'Pendingin', '2026-10-01');
        $this->buatTips('Tengah', 'Pendingin', '2026-10-02');
        $this->buatTips('Umum', 'Umum', '2026-10-04');

        $this->assertSame(['Terbaru', 'Tengah'], $this->daftar()->pluck('judul')->all());
    }

    public function test_kategori_tanpa_tips_memakai_satu_tips_umum_yang_bisa_ditandai(): void
    {
        $this->siapkanContoh();
        $this->buatTips('Tips pendingin', 'Pendingin');
        $this->buatTips('Umum lama', 'Umum', '2026-10-01');
        $umum = $this->buatTips('Umum baru', 'Umum', '2026-10-02');

        $hasil = $this->daftar();

        $this->assertSame(['Tips pendingin', 'Umum baru', 'Umum baru'], $hasil->pluck('judul')->all());
        $this->assertSame($this->riceCooker->id, $hasil[1]->alatId);
        $this->assertEqualsWithDelta(5.425, $hasil[1]->kwhHematPerBulan, 0.0001);

        // Tips yang sama di dua alat: tanda hanya berlaku untuk alat yang ditandai
        $this->service->tandai($this->user, $umum, $this->riceCooker);

        $this->assertSame([false, true, false], $this->daftar()->pluck('sudahDilakukan')->all());
    }

    public function test_tanpa_tarif_rupiah_null_tetapi_kwh_tetap_dihitung(): void
    {
        $this->siapkanContoh();
        $this->buatTips('Umum', 'Umum');

        $hasil = $this->daftar();

        $this->assertCount(3, $hasil);
        $this->assertSame([null, null, null], $hasil->pluck('rupiahHematPerBulan')->all());
        $this->assertEqualsWithDelta(1.395, $hasil[0]->kwhHematPerBulan, 0.0001);
    }

    public function test_hanya_tiga_alat_paling_boros(): void
    {
        $this->siapkanContoh();
        $this->catat($this->buatAlat('Charger HP', 'Elektronik', 5), '2026-10-01', 1);
        $this->buatTips('Umum', 'Umum');

        $this->assertSame(['Kipas', 'Rice cooker', 'Lampu LED'], $this->daftar()->pluck('namaAlat')->all());
    }

    public function test_alat_terhapus_dilewati_dan_alat_aktif_keempat_naik(): void
    {
        $this->siapkanContoh();
        $ac = $this->buatAlat('AC', 'Pendingin', 400);
        $this->catat($ac, '2026-10-01', 8);
        $this->buatTips('Umum', 'Umum');

        // Sebelum dihapus: AC paling boros, Lampu LED di urutan ke-4 tidak tampil
        $this->assertSame(['AC', 'Kipas', 'Rice cooker'], $this->daftar()->pluck('namaAlat')->all());

        $ac->delete();

        $this->assertSame(['Kipas', 'Rice cooker', 'Lampu LED'], $this->daftar()->pluck('namaAlat')->all());
    }

    public function test_tanpa_alat_semua_tips_umum_tanpa_angka(): void
    {
        $this->isiTarif();
        $this->buatTips('Umum lama', 'Umum', '2026-10-01');
        $this->buatTips('Umum baru', 'Umum', '2026-10-02');
        $this->buatTips('Tips dapur', 'Dapur');

        $hasil = $this->daftar();

        $this->assertSame(['Umum baru', 'Umum lama'], $hasil->pluck('judul')->all());
        $hasil->each(function (Rekomendasi $r) {
            $this->assertNull($r->alatId);
            $this->assertNull($r->namaAlat);
            $this->assertNull($r->kwhHematPerBulan);
            $this->assertNull($r->rupiahHematPerBulan);
            $this->assertNull($r->jamDikurangi);
            $this->assertFalse($r->sudahDilakukan);
        });
    }

    public function test_alat_tanpa_pemakaian_bulan_itu_tampil_tips_umum(): void
    {
        $this->siapkanContoh(); // catatan hanya di Oktober
        $this->buatTips('Umum', 'Umum');

        $hasil = $this->service->daftar($this->user, 2026, 11);

        $this->assertCount(1, $hasil);
        $this->assertNull($hasil[0]->alatId);
    }

    public function test_tandai_lalu_batalkan(): void
    {
        $this->siapkanContoh();
        $tips = $this->buatTips('Tips pendingin', 'Pendingin');

        $this->assertTrue($this->service->tandai($this->user, $tips, $this->kipas));
        $this->assertTrue($this->daftar()[0]->sudahDilakukan);

        $this->assertFalse($this->service->tandai($this->user, $tips, $this->kipas));
        $this->assertFalse($this->daftar()[0]->sudahDilakukan);
        $this->assertDatabaseCount('rekomendasi_ditandai', 0);
    }

    public function test_tanda_dan_pemakaian_user_lain_tidak_ikut(): void
    {
        $this->siapkanContoh();
        $tips = $this->buatTips('Tips pendingin', 'Pendingin');
        $lain = User::factory()->create();
        $alatLain = AlatListrik::factory()->for($lain)->create(['kategori' => 'Pendingin', 'daya_watt' => 1000]);
        $this->catat($alatLain, '2026-10-01', 24);
        // Baris user lain untuk tips & alat yang sama persis: tidak boleh terbaca maupun terhapus
        RekomendasiDitandai::factory()->create(['user_id' => $lain->id, 'tips_hemat_id' => $tips->id, 'alat_listrik_id' => $this->kipas->id]);

        $hasil = $this->daftar();

        $this->assertNotContains($alatLain->id, $hasil->pluck('alatId')->all());
        $this->assertFalse($hasil[0]->sudahDilakukan);
        $this->assertTrue($this->service->tandai($this->user, $tips, $this->kipas));
        $this->assertDatabaseCount('rekomendasi_ditandai', 2);
    }

    /** @return Collection<int, Rekomendasi> */
    private function daftar(): Collection
    {
        return $this->service->daftar($this->user, 2026, 10);
    }

    private function siapkanContoh(): void
    {
        $this->kipas = $this->buatAlat('Kipas', 'Pendingin', 45);
        $this->riceCooker = $this->buatAlat('Rice cooker', 'Dapur', 350);
        $this->lampu = $this->buatAlat('Lampu LED', 'Penerangan', 10, 2);

        $this->catat($this->kipas, '2026-10-01', 8);
        $this->catat($this->kipas, '2026-10-02', 6);
        $this->catat($this->riceCooker, '2026-10-01', 1);
        $this->catat($this->lampu, '2026-10-01', 5);
        $this->catat($this->lampu, '2026-10-02', 5);
    }

    private function isiTarif(): void
    {
        ProfilKost::factory()->for($this->user)->create(['tarif_per_kwh' => 1444.70]);
    }

    private function buatAlat(string $nama, string $kategori, int $daya, int $jumlah = 1): AlatListrik
    {
        return AlatListrik::factory()->for($this->user)->create([
            'nama_alat' => $nama, 'kategori' => $kategori, 'daya_watt' => $daya, 'jumlah' => $jumlah,
        ]);
    }

    private function catat(AlatListrik $alat, string $tanggal, float $jam): void
    {
        PemakaianHarian::factory()->for($alat, 'alatListrik')->create(['tanggal' => $tanggal, 'jam_pakai' => $jam]);
    }

    private function buatTips(string $judul, string $kategori, string $dibuat = '2026-10-01'): TipsHemat
    {
        return TipsHemat::factory()->create(['judul' => $judul, 'kategori' => $kategori, 'created_at' => $dibuat]);
    }
}
