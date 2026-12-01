<?php

namespace Tests\Feature;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\PembelianToken;
use App\Models\ProfilKost;
use App\Models\User;
use App\Services\LaporanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestView;
use Tests\TestCase;

/**
 * PBI 14 — Laporan Bulanan PDF. "Hari ini" = 15 Okt 2026. Service asli (tanpa mock).
 * Oktober = data PBI-03 (18,29 kWh) × tarif Rp1.444,70 = Rp26.423 (sama dengan PBI 18); faktor emisi 0,87.
 * September: Kipas 20 jam di 1 tanggal → 0,9 kWh/hari × 30 = 27,00 kWh → (18,29 − 27) ÷ 27 = −32,3%.
 */
class LaporanTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 10:00:00');
        config(['wattkost.faktor_emisi_default' => 0.87]);
        $this->withoutVite();
        $this->penghuni = User::factory()->create(['name' => 'Penghuni Satu']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ---------- Akses ----------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('laporan.index'))->assertRedirect(route('login'));
        $this->get(route('laporan.unduh', ['bulan' => '2026-10']))->assertRedirect(route('login'));
    }

    // ---------- Pratinjau ----------

    public function test_halaman_tampil_sesuai_contoh_angka(): void
    {
        $this->dataLengkap($this->penghuni);

        $this->actingAs($this->penghuni)->get(route('laporan.index', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertViewIs('laporan.index')
            ->assertSee('Ringkasan pemakaian dan biaya listrik Oktober 2026')
            ->assertSeeInOrder([
                'Total kWh', '18,29 kWh',
                'Total biaya', 'Rp26.423',
                'Bulan sebelumnya', '27,00 kWh',
                'Perbandingan', '↓ 32,3%',
                'Jejak karbon', '15,91 kg CO₂',
                'Total pembelian token', 'Rp150.000 (2×)',
            ])
            ->assertSeeInOrder(['3 Alat Terboros', '1. Kipas', '2. Rice cooker', '3. Lampu LED'])
            ->assertSee(route('laporan.unduh', ['bulan' => '2026-10']))
            ->assertSee('Grafik Laporan');
    }

    public function test_tanpa_parameter_bulan_memakai_bulan_berjalan(): void
    {
        $this->dataLengkap($this->penghuni);

        foreach ([[], ['bulan' => 'abc'], ['bulan' => '2027-01']] as $query) {
            $this->actingAs($this->penghuni)->get(route('laporan.index', $query))
                ->assertOk()
                ->assertSee('Oktober 2026')
                ->assertSee('18,29 kWh');
        }
    }

    public function test_filter_bulan(): void
    {
        $this->dataLengkap($this->penghuni);

        // September: Agustus tidak ada data → perbandingan "—"
        $this->actingAs($this->penghuni)->get(route('laporan.index', ['bulan' => '2026-09']))
            ->assertOk()
            ->assertSeeInOrder(['Total kWh', '27,00 kWh', 'Bulan sebelumnya', '0,00 kWh', 'Perbandingan', '—'])
            ->assertDontSee('18,29 kWh')
            ->assertSee(route('laporan.unduh', ['bulan' => '2026-09']));
    }

    public function test_tanpa_tarif_biaya_kosong(): void
    {
        $this->oktoberPbi03($this->penghuni); // tanpa profil kost

        $this->actingAs($this->penghuni)->get(route('laporan.index', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSeeInOrder(['Total kWh', '18,29 kWh', 'Total biaya', '—'])
            ->assertSee('Isi tarif di Profil Kost')
            ->assertSee(route('profil.show'));

        // Tetap bisa diunduh; baris biaya di PDF "—"
        $this->actingAs($this->penghuni)->get(route('laporan.unduh', ['bulan' => '2026-10']))->assertOk();
        $this->pdfView($this->penghuni, 2026, 10)
            ->assertSeeInOrder(['Total biaya', '—'])
            ->assertSee('Isi tarif di Profil Kost');
    }

    // ---------- Unduh PDF ----------

    public function test_unduh_pdf_berhasil(): void
    {
        $this->dataLengkap($this->penghuni);

        $respons = $this->actingAs($this->penghuni)->get(route('laporan.unduh', ['bulan' => '2026-10']));

        $respons->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment', $respons->headers->get('content-disposition'));
        $this->assertStringContainsString('laporan-wattkost-2026-10.pdf', $respons->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $respons->getContent());
    }

    public function test_isi_pdf_sama_dengan_pratinjau(): void
    {
        $this->dataLengkap($this->penghuni);

        $this->pdfView($this->penghuni, 2026, 10)
            ->assertSee('Laporan Pemakaian Listrik — Oktober 2026')
            ->assertSee('Penghuni: Penghuni Satu')
            ->assertSee('Kost: Kost Melati')
            ->assertSeeInOrder([
                'Total kWh', '18,29 kWh',
                'Total biaya', 'Rp26.423',
                'Bulan sebelumnya', '27,00 kWh',
                'Perbandingan', 'Turun 32,3%',
                'Jejak karbon', '15,91 kg CO₂',
                'Total pembelian token', 'Rp150.000 (2 transaksi)',
            ])
            ->assertSeeInOrder(['3 Alat Terboros', 'Kipas', 'Rice cooker', 'Lampu LED'])
            ->assertSee('Dibuat pada 15 Okt 2026 10:00');
    }

    public function test_bulan_tanpa_data_tidak_bisa_diunduh(): void
    {
        $this->dataLengkap($this->penghuni);

        // Pratinjau: pesan A1 + tombol Unduh nonaktif (bukan tautan)
        $this->actingAs($this->penghuni)->get(route('laporan.index', ['bulan' => '2026-08']))
            ->assertOk()
            ->assertSee('Belum ada data pemakaian di bulan ini')
            ->assertSee('disabled="disabled" data-unduh-pdf="data-unduh-pdf"', false)
            ->assertDontSee(route('laporan.unduh', ['bulan' => '2026-08']))
            ->assertDontSee('Ringkasan Bulanan');

        // Akses langsung URL unduh → kembali ke laporan dengan pesan gagal, bukan PDF
        $this->actingAs($this->penghuni)->get(route('laporan.unduh', ['bulan' => '2026-08']))
            ->assertRedirect(route('laporan.index', ['bulan' => '2026-08']))
            ->assertSessionHas('gagal', 'Belum ada data pemakaian di bulan ini, jadi laporan belum bisa diunduh.');
    }

    public function test_penghuni_tanpa_alat_tidak_bisa_diunduh(): void
    {
        $this->actingAs($this->penghuni)->get(route('laporan.index'))
            ->assertOk()
            ->assertSee('Belum ada data pemakaian di bulan ini')
            ->assertSee(route('pemakaian.index'));

        $this->actingAs($this->penghuni)->get(route('laporan.unduh'))
            ->assertRedirect(route('laporan.index', ['bulan' => '2026-10']));
    }

    // ---------- Data milik user login ----------

    public function test_data_user_lain_tidak_ikut(): void
    {
        $this->dataLengkap($this->penghuni);

        $lain = User::factory()->create(['name' => 'Tetangga Kamar']);
        ProfilKost::factory()->for($lain)->create(['nama_kost' => 'Kost Mawar', 'tarif_per_kwh' => 605.00]);
        $this->catat($this->alat($lain, 'AC Tetangga', 800, 1), '2026-10-05', 10);
        $this->beliToken($lain, '2026-10-05', 500000);

        $this->actingAs($this->penghuni)->get(route('laporan.index', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSee('18,29 kWh')
            ->assertSee('Rp150.000 (2×)')
            ->assertDontSee('AC Tetangga')
            ->assertDontSee('Rp500.000');

        $this->pdfView($this->penghuni, 2026, 10)
            ->assertSee('18,29 kWh')
            ->assertDontSee('AC Tetangga')
            ->assertDontSee('Tetangga Kamar')
            ->assertDontSee('Kost Mawar');

        // User lain yang hanya punya data sendiri juga tidak melihat data penghuni
        $this->actingAs($lain)->get(route('laporan.index', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSee('AC Tetangga')
            ->assertDontSee('Kipas');
    }

    // ---------- Data uji ----------

    /** PBI-03 Oktober + September 27 kWh + tarif + 2 token Oktober (Rp150.000) + 1 token September. */
    private function dataLengkap(User $pemilik): void
    {
        ProfilKost::factory()->for($pemilik)->create(['nama_kost' => 'Kost Melati', 'tarif_per_kwh' => 1444.70]);
        $this->oktoberPbi03($pemilik);

        $kipas = $pemilik->alatListrik()->where('nama_alat', 'Kipas')->first();
        $this->catat($kipas, '2026-09-10', 20);

        $this->beliToken($pemilik, '2026-10-03', 50000);
        $this->beliToken($pemilik, '2026-10-17', 100000);
        $this->beliToken($pemilik, '2026-09-28', 75000);
    }

    /** Data PBI-03 Oktober 2026 (2 tanggal tercatat): Kipas 9,765 · Lampu LED 3,1 · Rice cooker 5,425 kWh/bulan. */
    private function oktoberPbi03(User $pemilik): void
    {
        $kipas = $this->alat($pemilik, 'Kipas', 45, 1);
        $lampu = $this->alat($pemilik, 'Lampu LED', 10, 2);
        $riceCooker = $this->alat($pemilik, 'Rice cooker', 350, 1);

        $this->catat($kipas, '2026-10-01', 8);
        $this->catat($kipas, '2026-10-02', 6);
        $this->catat($lampu, '2026-10-01', 5);
        $this->catat($lampu, '2026-10-02', 5);
        $this->catat($riceCooker, '2026-10-01', 1);
    }

    /** Render isi PDF (HTML sebelum diubah DomPDF) dengan data yang sama seperti controller. */
    private function pdfView(User $user, int $tahun, int $bulan): TestView
    {
        return $this->view('laporan.pdf', [
            'hasil' => app(LaporanService::class)->bulanan($user, $tahun, $bulan),
            'namaPenghuni' => $user->name,
            'namaKost' => $user->profilKost?->nama_kost,
            'dibuatPada' => now(),
        ]);
    }

    private function alat(User $pemilik, string $nama, int $daya, int $jumlah): AlatListrik
    {
        return AlatListrik::factory()->for($pemilik)->create(['nama_alat' => $nama, 'daya_watt' => $daya, 'jumlah' => $jumlah]);
    }

    private function catat(AlatListrik $alat, string $tanggal, float $jam): void
    {
        PemakaianHarian::factory()->for($alat, 'alatListrik')->create(['tanggal' => $tanggal, 'jam_pakai' => $jam]);
    }

    private function beliToken(User $pemilik, string $tanggal, int $nominal): void
    {
        PembelianToken::factory()->for($pemilik)->create(['tanggal_beli' => $tanggal, 'nominal' => $nominal]);
    }
}
