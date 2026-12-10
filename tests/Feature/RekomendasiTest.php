<?php

namespace Tests\Feature;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\ProfilKost;
use App\Models\TipsHemat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** PBI 12 Rekomendasi Hemat. Contoh angka dari docs/pbi/PBI-12-rekomendasi-hemat.md (Okt 2026 = 31 hari). */
class RekomendasiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-10-14 09:00'));
        $this->user = User::factory()->create();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('rekomendasi.index'))->assertRedirect(route('login'));
        $this->post(route('rekomendasi.tandai'))->assertRedirect(route('login'));
    }

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        ProfilKost::factory()->for($this->user)->create(['tarif_per_kwh' => 1444.70]);
        $this->alatDipakai('Kipas', 'Pendingin', 45, 7);
        $this->buatTips('Tips pendingin', 'Pendingin');

        // 45 × 1 jam ÷ 1000 × 31 = 1,395 → 1,40 kWh; × 1.444,70 = Rp2.015
        $this->actingAs($this->user)->get(route('rekomendasi.index'))
            ->assertOk()
            ->assertSeeInOrder(['Coba Simulasi', 'Kipas', 'Tips pendingin', '1,40 kWh/bulan', 'Rp2.015/bulan',
                'jika pemakaian dikurangi 1 jam per hari', 'Tandai Sudah Dilakukan'])
            ->assertSee('href="'.route('simulasi.index').'"', false)
            ->assertDontSee('✓ Sudah dilakukan')
            ->assertDontSee('jika tidak dipakai');
    }

    public function test_keterangan_alat_yang_dipakai_kurang_dari_satu_jam(): void
    {
        $this->alatDipakai('Rice cooker', 'Dapur', 350, 0.5);
        $this->buatTips('Tips dapur', 'Dapur');

        $this->actingAs($this->user)->get(route('rekomendasi.index'))
            ->assertSee('jika tidak dipakai')
            ->assertDontSee('jika pemakaian dikurangi 1 jam per hari');
    }

    public function test_tanpa_tarif_rupiah_tampil_strip(): void
    {
        $this->alatDipakai('Kipas', 'Pendingin', 45, 7);
        $this->buatTips('Tips pendingin', 'Pendingin');

        $this->actingAs($this->user)->get(route('rekomendasi.index'))
            ->assertOk()
            ->assertSeeInOrder(['1,40 kWh/bulan', '<p class="font-bold">—</p>'], false)
            ->assertDontSee('Rp');
    }

    public function test_tandai_sudah_dilakukan(): void
    {
        $alat = $this->alatDipakai('Kipas', 'Pendingin', 45, 7);
        $tips = $this->buatTips('Tips pendingin', 'Pendingin');

        $this->actingAs($this->user)->post(route('rekomendasi.tandai'), $this->isian($tips, $alat) + ['tab' => 'belum'])
            ->assertRedirect(route('rekomendasi.index', ['tab' => 'belum'])) // kembali ke tab asal
            ->assertSessionHas('sukses', 'Rekomendasi ditandai sudah dilakukan.');

        $this->assertDatabaseHas('rekomendasi_ditandai', ['user_id' => $this->user->id] + $this->isian($tips, $alat));
        $this->get(route('rekomendasi.index'))
            ->assertSee(['✓ Sudah dilakukan', 'Batalkan Tanda'])
            ->assertDontSee('Tandai Sudah Dilakukan');
    }

    public function test_tandai_lagi_membatalkan(): void
    {
        $alat = $this->alatDipakai('Kipas', 'Pendingin', 45, 7);
        $tips = $this->buatTips('Tips pendingin', 'Pendingin');
        $this->actingAs($this->user)->post(route('rekomendasi.tandai'), $this->isian($tips, $alat));
        $this->assertDatabaseCount('rekomendasi_ditandai', 1);

        $this->post(route('rekomendasi.tandai'), $this->isian($tips, $alat) + ['tab' => 'sudah'])
            ->assertRedirect(route('rekomendasi.index', ['tab' => 'sudah']))
            ->assertSessionHas('sukses', 'Tanda rekomendasi dibatalkan.');

        $this->assertDatabaseCount('rekomendasi_ditandai', 0);
    }

    public function test_tandai_alat_user_lain_ditolak(): void
    {
        $tips = $this->buatTips('Tips pendingin', 'Pendingin');
        $alatLain = AlatListrik::factory()->create();

        $this->actingAs($this->user)->from(route('rekomendasi.index'))
            ->post(route('rekomendasi.tandai'), $this->isian($tips, $alatLain))
            ->assertRedirect(route('rekomendasi.index'))
            ->assertSessionHasErrors(['alat_listrik_id' => 'Alat listrik tidak ditemukan.']);

        $this->assertDatabaseCount('rekomendasi_ditandai', 0);
        $this->get(route('rekomendasi.index'))->assertSee('Alat listrik tidak ditemukan.');
    }

    public function test_tandai_alat_terhapus_ditolak(): void
    {
        $alat = $this->alatDipakai('Kipas', 'Pendingin', 45, 7);
        $tips = $this->buatTips('Tips pendingin', 'Pendingin');
        $alat->delete();

        $this->actingAs($this->user)->post(route('rekomendasi.tandai'), $this->isian($tips, $alat))
            ->assertSessionHasErrors('alat_listrik_id');

        $this->assertDatabaseCount('rekomendasi_ditandai', 0);
    }

    public function test_tandai_data_tidak_valid_menampilkan_error(): void
    {
        $this->actingAs($this->user)->post(route('rekomendasi.tandai'))
            ->assertSessionHasErrors(['tips_hemat_id', 'alat_listrik_id']);

        $this->post(route('rekomendasi.tandai'), ['tips_hemat_id' => 999, 'alat_listrik_id' => ['x']])
            ->assertSessionHasErrors(['tips_hemat_id', 'alat_listrik_id']);
    }

    public function test_tab_sudah_dan_belum(): void
    {
        $kipas = $this->alatDipakai('Kipas', 'Pendingin', 45, 7);
        $this->alatDipakai('Rice cooker', 'Dapur', 350, 0.5);
        $tipsKipas = $this->buatTips('Tips pendingin', 'Pendingin');
        $this->buatTips('Tips dapur', 'Dapur');
        $this->actingAs($this->user);

        // Belum ada yang ditandai: tab "sudah" kosong
        $this->get(route('rekomendasi.index', ['tab' => 'sudah']))->assertSee('Belum ada yang ditandai');

        $this->user->rekomendasiDitandai()->create($this->isian($tipsKipas, $kipas));

        $this->get(route('rekomendasi.index', ['tab' => 'sudah']))->assertSee('Tips pendingin')->assertDontSee('Tips dapur');
        $this->get(route('rekomendasi.index', ['tab' => 'belum']))->assertSee('Tips dapur')->assertDontSee('Tips pendingin');
        $this->get(route('rekomendasi.index', ['tab' => 'semua']))->assertSee(['Tips pendingin', 'Tips dapur']);
    }

    /** @return array<string, array{string}> */
    public static function tabTidakDikenal(): array
    {
        return ['array' => ['?tab[]=x'], 'array bersarang' => ['?tab[a][b]=sudah'], 'ngawur' => ['?tab=ngawur'], 'kosong' => ['?tab=']];
    }

    #[DataProvider('tabTidakDikenal')]
    public function test_tab_tidak_dikenal_jatuh_ke_semua(string $query): void
    {
        $this->alatDipakai('Kipas', 'Pendingin', 45, 7);
        $this->buatTips('Tips pendingin', 'Pendingin');

        $response = $this->actingAs($this->user)->get(route('rekomendasi.index').$query)
            ->assertOk()
            ->assertSee('Tips pendingin');

        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>Semua</', $response->getContent());
    }

    public function test_tanpa_data_tampil_tips_umum(): void
    {
        $this->buatTips('Tips umum', 'Umum');
        $this->buatTips('Tips dapur', 'Dapur');

        $this->actingAs($this->user)->get(route('rekomendasi.index'))
            ->assertOk()
            ->assertSee(['Tips umum', 'Catat Pemakaian'])
            ->assertSee('href="'.route('pemakaian.index').'"', false)
            ->assertDontSee('Tips dapur')
            ->assertDontSee('Potensi hemat')
            ->assertDontSee('Tandai Sudah Dilakukan');
    }

    public function test_hanya_memakai_catatan_bulan_berjalan(): void
    {
        $alat = AlatListrik::factory()->for($this->user)->create(['nama_alat' => 'Kipas', 'kategori' => 'Pendingin']);
        PemakaianHarian::factory()->for($alat, 'alatListrik')->create(['tanggal' => '2026-09-30', 'jam_pakai' => 7]);
        $this->buatTips('Tips pendingin', 'Pendingin');
        $this->buatTips('Tips umum', 'Umum');

        $this->actingAs($this->user)->get(route('rekomendasi.index'))->assertSee('Tips umum')->assertDontSee('Tips pendingin');
    }

    public function test_alat_user_lain_tidak_tampil(): void
    {
        $lain = AlatListrik::factory()->create(['nama_alat' => 'AC tetangga', 'kategori' => 'Pendingin']);
        PemakaianHarian::factory()->for($lain, 'alatListrik')->create(['tanggal' => '2026-10-01', 'jam_pakai' => 10]);
        $this->buatTips('Tips pendingin', 'Pendingin');

        $this->actingAs($this->user)->get(route('rekomendasi.index'))->assertOk()->assertDontSee('AC tetangga');
    }

    public function test_tombol_rekomendasi_muncul_di_target_hemat(): void
    {
        $this->actingAs($this->user)->get(route('target.index'))
            ->assertOk()
            ->assertSee('Lihat Rekomendasi Hemat')
            ->assertSee('href="'.route('rekomendasi.index').'"', false);
    }

    /** Alat milik user dengan satu catatan di bulan berjalan (rata-rata jam per hari = $jam). */
    private function alatDipakai(string $nama, string $kategori, int $daya, float $jam): AlatListrik
    {
        $alat = AlatListrik::factory()->for($this->user)->create([
            'nama_alat' => $nama, 'kategori' => $kategori, 'daya_watt' => $daya, 'jumlah' => 1,
        ]);
        PemakaianHarian::factory()->for($alat, 'alatListrik')->create(['tanggal' => '2026-10-01', 'jam_pakai' => $jam]);

        return $alat;
    }

    private function buatTips(string $judul, string $kategori): TipsHemat
    {
        return TipsHemat::factory()->create(['judul' => $judul, 'kategori' => $kategori, 'isi' => 'Isi tips.']);
    }

    /** @return array{tips_hemat_id: int, alat_listrik_id: int} */
    private function isian(TipsHemat $tips, AlatListrik $alat): array
    {
        return ['tips_hemat_id' => $tips->id, 'alat_listrik_id' => $alat->id];
    }
}
