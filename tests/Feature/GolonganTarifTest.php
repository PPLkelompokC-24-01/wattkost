<?php

namespace Tests\Feature;

use App\Models\GolonganTarif;
use App\Models\ProfilKost;
use App\Models\User;
use App\Services\TarifService;
use Database\Seeders\GolonganTarifSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Tests\TestCase;

/** PBI 26 — Kelola Golongan Tarif PLN (admin). Data awal = 6 golongan dari GolonganTarifSeeder. */
class GolonganTarifTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(GolonganTarifSeeder::class);
        $this->admin = User::factory()->admin()->create();
    }

    private function golongan(string $nama): GolonganTarif
    {
        return GolonganTarif::where('nama', $nama)->firstOrFail();
    }

    private function dataValid(array $ubahan = []): array
    {
        return [
            '_form' => 'tambah',
            'nama' => 'Uji 7.700 VA',
            'daya_va' => 7700,
            'tarif_per_kwh' => 1699.53,
            ...$ubahan,
        ];
    }

    private function penghuniMemakai(string $nama, float $tarif = 1444.70): User
    {
        $penghuni = User::factory()->create();
        ProfilKost::factory()->for($penghuni)->create(['golongan_tarif' => $nama, 'tarif_per_kwh' => $tarif, 'daya_va' => 1300]);

        return $penghuni;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $golongan = $this->golongan('R-1/TR 1.300 VA');

        $this->get(route('admin.golongan.index'))->assertRedirect(route('login'));
        $this->post(route('admin.golongan.store'), $this->dataValid())->assertRedirect(route('login'));
        $this->put(route('admin.golongan.update', $golongan), $this->dataValid())->assertRedirect(route('login'));
        $this->delete(route('admin.golongan.destroy', $golongan))->assertRedirect(route('login'));
        $this->assertDatabaseCount('golongan_tarif', 6);
    }

    public function test_penghuni_tidak_bisa_membuka_halaman_admin(): void
    {
        $golongan = $this->golongan('R-1/TR 1.300 VA');

        $this->actingAs(User::factory()->create());

        $this->get(route('admin.golongan.index'))->assertForbidden();
        $this->post(route('admin.golongan.store'), $this->dataValid())->assertForbidden();
        $this->put(route('admin.golongan.update', $golongan), $this->dataValid(['_form' => 'ubah', 'tarif_per_kwh' => 1]))->assertForbidden();
        $this->delete(route('admin.golongan.destroy', $golongan))->assertForbidden();

        $this->assertDatabaseCount('golongan_tarif', 6);
        $this->assertSame('1444.70', $golongan->fresh()->tarif_per_kwh);
    }

    public function test_halaman_tampil_untuk_admin(): void
    {
        $this->penghuniMemakai('R-1/TR 1.300 VA');
        $this->penghuniMemakai('R-1/TR 1.300 VA');

        $this->actingAs($this->admin)->get(route('admin.golongan.index'))
            ->assertOk()
            ->assertSee('Golongan Tarif')
            ->assertSee('+ Tambah Golongan')
            // urut daya: 450 subsidi → ... → 1.300 (2 pemakai) → ... → R-2
            ->assertSeeInOrder([
                'R-1/TR 450 VA (subsidi)', '450 VA', 'Rp415,00', 'Subsidi', '0 penghuni',
                'R-1/TR 1.300 VA', '1.300 VA', 'Rp1.444,70', 'Non-subsidi', '2 penghuni',
                'R-2/TR 3.500–5.500 VA', '3.500 VA', 'Rp1.699,53',
            ]);
    }

    public function test_empty_state_saat_tabel_kosong(): void
    {
        GolonganTarif::query()->delete();

        $this->actingAs($this->admin)->get(route('admin.golongan.index'))
            ->assertOk()
            ->assertSee('Belum ada golongan tarif');
    }

    public function test_simpan_data_valid(): void
    {
        $this->actingAs($this->admin)->post(route('admin.golongan.store'), $this->dataValid(['subsidi' => '1']))
            ->assertRedirect(route('admin.golongan.index'))
            ->assertSessionHas('sukses', 'Golongan tarif berhasil ditambahkan.');

        $this->assertDatabaseHas('golongan_tarif', ['nama' => 'Uji 7.700 VA', 'daya_va' => 7700, 'tarif_per_kwh' => 1699.53, 'subsidi' => true]);
    }

    public function test_subsidi_tidak_dicentang_disimpan_false(): void
    {
        $this->actingAs($this->admin)->post(route('admin.golongan.store'), $this->dataValid())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('golongan_tarif', ['nama' => 'Uji 7.700 VA', 'subsidi' => false]);
    }

    public function test_simpan_data_tidak_valid_menampilkan_error(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.golongan.index'))
            ->post(route('admin.golongan.store'), $this->dataValid([
                'nama' => '',
                'daya_va' => 0,
                'tarif_per_kwh' => 0, // UC: tarif 0 ditolak (gt:0)
            ]))
            ->assertRedirect(route('admin.golongan.index'))
            ->assertSessionHasErrors(['nama', 'daya_va', 'tarif_per_kwh'])
            ->assertSessionHasInput('_form', 'tambah');

        $this->assertDatabaseCount('golongan_tarif', 6);
    }

    public function test_pesan_error_berbahasa_indonesia(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.golongan.store'), $this->dataValid(['nama' => '']))
            ->assertSessionHasErrors(['nama' => 'Kolom nama golongan wajib diisi.']);
    }

    public function test_nama_dobel_ditolak(): void
    {
        // UC-26 A1
        $this->actingAs($this->admin)
            ->post(route('admin.golongan.store'), $this->dataValid(['nama' => 'R-1/TR 1.300 VA']))
            ->assertSessionHasErrors(['nama' => 'nama golongan sudah digunakan.']);

        $this->assertDatabaseCount('golongan_tarif', 6);
    }

    public function test_tarif_lebih_dari_5000_ditolak(): void
    {
        // Batas sama dengan form Profil Kost, supaya penghuni tetap bisa menyimpan profilnya.
        $this->actingAs($this->admin)
            ->post(route('admin.golongan.store'), $this->dataValid(['tarif_per_kwh' => 5000.01]))
            ->assertSessionHasErrors('tarif_per_kwh');

        $this->assertDatabaseMissing('golongan_tarif', ['nama' => 'Uji 7.700 VA']);
    }

    public function test_halaman_ubah_menampilkan_data_lama_dan_peringatan_pemakai(): void
    {
        $this->penghuniMemakai('R-1/TR 1.300 VA');
        $this->penghuniMemakai('R-1/TR 1.300 VA');
        $this->penghuniMemakai('R-1/TR 1.300 VA');
        $golongan = $this->golongan('R-1/TR 1.300 VA');
        $peringatan = 'Mengubah tarif akan memperbarui tarif 3 penghuni yang memakai golongan ini.';

        $this->actingAs($this->admin)->get(route('admin.golongan.index'))
            ->assertDontSee($peringatan); // hanya di modal Ubah

        $this->get(route('admin.golongan.index', ['ubah' => $golongan->id]))
            ->assertOk()
            ->assertSee('Ubah Golongan Tarif')
            ->assertSee(route('admin.golongan.update', $golongan), false)
            ->assertSee('value="R-1/TR 1.300 VA"', false)
            ->assertSee('value="1444.70"', false)
            ->assertSee($peringatan);
    }

    public function test_ubah_golongan_tanpa_pemakai_tidak_menampilkan_peringatan(): void
    {
        $golongan = $this->golongan('R-2/TR 3.500–5.500 VA');

        $this->actingAs($this->admin)->get(route('admin.golongan.index', ['ubah' => $golongan->id]))
            ->assertOk()
            ->assertDontSee('Mengubah tarif akan memperbarui');
    }

    public function test_ubah_id_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->actingAs($this->admin)->get(route('admin.golongan.index', ['ubah' => 999]))->assertNotFound();
    }

    public function test_ubah_golongan_valid(): void
    {
        $golongan = $this->golongan('R-2/TR 3.500–5.500 VA');

        // nama milik data itu sendiri tidak dianggap dobel
        $this->actingAs($this->admin)
            ->put(route('admin.golongan.update', $golongan), $this->dataValid([
                '_form' => 'ubah', 'nama' => 'R-2/TR 3.500–5.500 VA', 'daya_va' => 3500, 'tarif_per_kwh' => 1700,
            ]))
            ->assertRedirect(route('admin.golongan.index'))
            ->assertSessionHas('sukses', 'Golongan tarif berhasil diperbarui.');

        $this->assertSame('1700.00', $golongan->fresh()->tarif_per_kwh);
    }

    public function test_ubah_ke_nama_golongan_lain_ditolak_dan_membuka_lagi_modal_ubah(): void
    {
        $golongan = $this->golongan('R-1/TR 2.200 VA');
        $halamanUbah = route('admin.golongan.index', ['ubah' => $golongan->id]);

        $this->actingAs($this->admin)
            ->from($halamanUbah)
            ->put(route('admin.golongan.update', $golongan), $this->dataValid(['_form' => 'ubah', 'nama' => 'R-1/TR 1.300 VA']))
            ->assertRedirect($halamanUbah)
            ->assertSessionHasErrors('nama')
            ->assertSessionHasInput('_form', 'ubah');

        $this->assertSame('R-1/TR 2.200 VA', $golongan->fresh()->nama);
    }

    public function test_ubah_tarif_memperbarui_profil_penghuni(): void
    {
        $penghuni1 = $this->penghuniMemakai('R-1/TR 1.300 VA');
        $penghuniLain = $this->penghuniMemakai('R-1/TR 2.200 VA');
        $golongan = $this->golongan('R-1/TR 1.300 VA');

        $this->actingAs($this->admin)
            ->put(route('admin.golongan.update', $golongan), $this->dataValid([
                '_form' => 'ubah', 'nama' => 'R-1/TR 1.300 VA', 'daya_va' => 1300, 'tarif_per_kwh' => 1500,
            ]))
            ->assertSessionHasNoErrors();

        $tarif = app(TarifService::class);
        // 1.444,70 → 1.500,00. Estimasi Kipas Okt 2026: round(9,765 kWh × 1.500) = Rp14.648
        $this->assertSame(1500.0, $tarif->tarifPerKwh($penghuni1->fresh()));
        $this->assertSame(14648.0, round(9.765 * $tarif->tarifPerKwh($penghuni1->fresh())));
        $this->assertSame(1444.7, $tarif->tarifPerKwh($penghuniLain->fresh())); // golongan lain tidak tersentuh

        // Profil Kost penghuni ikut menampilkan tarif baru
        $this->actingAs($penghuni1)->get(route('profil.show'))->assertSee('Rp1.500,00/kWh');
    }

    public function test_ubah_nama_memperbarui_profil_penghuni(): void
    {
        $penghuni1 = $this->penghuniMemakai('R-1/TR 1.300 VA');
        $golongan = $this->golongan('R-1/TR 1.300 VA');

        $this->actingAs($this->admin)
            ->put(route('admin.golongan.update', $golongan), $this->dataValid([
                '_form' => 'ubah', 'nama' => 'R-1/TR 1.300 VA Baru', 'daya_va' => 1300, 'tarif_per_kwh' => 1444.70,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('profil_kost', ['user_id' => $penghuni1->id, 'golongan_tarif' => 'R-1/TR 1.300 VA Baru']);
        $this->assertDatabaseMissing('profil_kost', ['golongan_tarif' => 'R-1/TR 1.300 VA']);
    }

    public function test_hapus_golongan(): void
    {
        $golongan = $this->golongan('R-2/TR 3.500–5.500 VA');

        $this->actingAs($this->admin)->get(route('admin.golongan.index'))
            ->assertSee('confirm('.Js::from('Yakin hapus "R-2/TR 3.500–5.500 VA"?').')', false);

        $this->delete(route('admin.golongan.destroy', $golongan))
            ->assertRedirect(route('admin.golongan.index'))
            ->assertSessionHas('sukses', 'Golongan tarif berhasil dihapus.');

        $this->assertModelMissing($golongan);
    }

    public function test_hapus_golongan_terpakai_ditolak(): void
    {
        // UC-26 A2
        $this->penghuniMemakai('R-1/TR 1.300 VA');
        $this->penghuniMemakai('R-1/TR 1.300 VA');
        $this->penghuniMemakai('R-1/TR 1.300 VA');
        $golongan = $this->golongan('R-1/TR 1.300 VA');

        $this->actingAs($this->admin)->delete(route('admin.golongan.destroy', $golongan))
            ->assertRedirect(route('admin.golongan.index'))
            ->assertSessionHas('gagal', 'Golongan ini dipakai 3 penghuni, tidak bisa dihapus.')
            ->assertSessionMissing('sukses');

        $this->assertModelExists($golongan);
    }

    public function test_profil_kost_memakai_daftar_dari_tabel(): void
    {
        GolonganTarif::factory()->create(['nama' => 'Uji 7.700 VA', 'daya_va' => 7700, 'tarif_per_kwh' => 1699.53]);
        $penghuni = User::factory()->create();

        $this->actingAs($penghuni)->get(route('profil.show'))
            ->assertSee('<option value="Uji 7.700 VA"', false);

        // golongan dari tabel diterima; golongan yang sudah dihapus admin ditolak
        $this->put(route('profil.update'), [
            'nama_kost' => 'Kost Anggrek', 'golongan_tarif' => 'Uji 7.700 VA', 'daya_va' => 6600, 'tarif_per_kwh' => 1699.53,
        ])->assertSessionHasNoErrors();

        $this->golongan('R-2/TR 3.500–5.500 VA')->delete();
        $this->put(route('profil.update'), [
            'nama_kost' => 'Kost Anggrek', 'golongan_tarif' => 'R-2/TR 3.500–5.500 VA', 'daya_va' => 3500, 'tarif_per_kwh' => 1699.53,
        ])->assertSessionHasErrors('golongan_tarif');
    }
}
