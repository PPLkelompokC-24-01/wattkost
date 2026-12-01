<?php

namespace Tests\Feature;

use App\Models\AnggotaPatungan;
use App\Models\PatunganBagian;
use App\Models\PatunganToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnggotaPatunganTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->penghuni = User::factory()->create();
    }

    private function buatAnggota(User $pemilik, string $nama, ?string $kamar = null): AnggotaPatungan
    {
        return AnggotaPatungan::factory()->for($pemilik)->create(['nama' => $nama, 'kamar' => $kamar]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $anggota = $this->buatAnggota($this->penghuni, 'Alya', 'A02');

        $this->get(route('patungan.anggota.index'))->assertRedirect(route('login'));
        $this->post(route('patungan.anggota.store'), ['nama' => 'Budi'])->assertRedirect(route('login'));
        $this->put(route('patungan.anggota.update', $anggota), ['nama' => 'Budi'])->assertRedirect(route('login'));
        $this->delete(route('patungan.anggota.destroy', $anggota))->assertRedirect(route('login'));

        $this->assertDatabaseCount('anggota_patungan', 1);
        $this->assertNotSoftDeleted($anggota);
    }

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $alya = $this->buatAnggota($this->penghuni, 'Alya', 'A02');
        $this->buatAnggota($this->penghuni, 'Budi');
        $this->buatAnggota(User::factory()->create(), 'Citra Milik Orang Lain');

        // Alya pernah ikut 2 kali patungan
        $patungan = PatunganToken::factory()->for($this->penghuni)->count(2)->create();
        foreach ($patungan as $p) {
            PatunganBagian::factory()->for($p)->create(['anggota_patungan_id' => $alya->id]);
        }

        $this->actingAs($this->penghuni)
            ->get(route('patungan.anggota.index'))
            ->assertOk()
            ->assertViewIs('patungan.anggota.index')
            ->assertSee('+ Tambah Teman')
            // Urut nama: Alya lalu Budi (kamar kosong tampil "–")
            ->assertSeeInOrder(['Alya', 'A02', '2 kali', 'Budi', '–', '0 kali'])
            ->assertDontSee('Citra Milik Orang Lain');
    }

    public function test_daftar_kosong_menampilkan_empty_state(): void
    {
        $this->actingAs($this->penghuni)
            ->get(route('patungan.anggota.index'))
            ->assertOk()
            ->assertSee('Belum ada teman patungan');
    }

    public function test_simpan_anggota_valid(): void
    {
        $this->actingAs($this->penghuni)
            ->post(route('patungan.anggota.store'), ['_form' => 'tambah', 'nama' => 'Alya', 'kamar' => 'A02'])
            ->assertRedirect(route('patungan.anggota.index'))
            ->assertSessionHas('sukses', 'Teman patungan berhasil ditambahkan.');

        $this->assertDatabaseHas('anggota_patungan', [
            'user_id' => $this->penghuni->id,
            'nama' => 'Alya',
            'kamar' => 'A02',
        ]);
    }

    public function test_simpan_anggota_tanpa_kamar_boleh(): void
    {
        $this->actingAs($this->penghuni)
            ->post(route('patungan.anggota.store'), ['nama' => 'Budi', 'kamar' => ''])
            ->assertRedirect(route('patungan.anggota.index'));

        $this->assertDatabaseHas('anggota_patungan', ['user_id' => $this->penghuni->id, 'nama' => 'Budi', 'kamar' => null]);
    }

    public function test_simpan_anggota_tidak_valid(): void
    {
        $this->actingAs($this->penghuni)
            ->from(route('patungan.anggota.index'))
            ->post(route('patungan.anggota.store'), [
                '_form' => 'tambah',
                'nama' => '',
                'kamar' => str_repeat('A', 21),
            ])
            ->assertRedirect(route('patungan.anggota.index'))
            ->assertSessionHasErrors(['nama', 'kamar'])
            ->assertSessionHasInput('_form', 'tambah');

        $this->actingAs($this->penghuni)
            ->post(route('patungan.anggota.store'), ['nama' => str_repeat('N', 101)])
            ->assertSessionHasErrors('nama');

        $this->assertDatabaseCount('anggota_patungan', 0);
    }

    public function test_ubah_anggota(): void
    {
        $alya = $this->buatAnggota($this->penghuni, 'Alya', 'A02');

        // Modal ubah terbuka lewat ?ubah={id}
        $this->actingAs($this->penghuni)
            ->get(route('patungan.anggota.index', ['ubah' => $alya->id]))
            ->assertOk()
            ->assertSee('Ubah Teman')
            ->assertSee(route('patungan.anggota.update', $alya), false);

        // Nama tetap sama (milik anggota itu sendiri) tidak dianggap dobel
        $this->actingAs($this->penghuni)
            ->put(route('patungan.anggota.update', $alya), ['_form' => 'ubah', 'nama' => 'Alya', 'kamar' => 'A05'])
            ->assertRedirect(route('patungan.anggota.index'))
            ->assertSessionHas('sukses', 'Teman patungan berhasil diperbarui.');

        $this->assertSame('A05', $alya->fresh()->kamar);
    }

    public function test_ubah_ke_nama_anggota_lain_ditolak(): void
    {
        $this->buatAnggota($this->penghuni, 'Alya');
        $budi = $this->buatAnggota($this->penghuni, 'Budi');

        $this->actingAs($this->penghuni)
            ->put(route('patungan.anggota.update', $budi), ['_form' => 'ubah', 'nama' => 'Alya'])
            ->assertSessionHasErrors(['nama' => 'Nama ini sudah ada di daftar teman patunganmu.']);

        $this->assertSame('Budi', $budi->fresh()->nama);
    }

    public function test_hapus_anggota_soft_delete(): void
    {
        $alya = $this->buatAnggota($this->penghuni, 'Alya', 'A02');
        $patungan = PatunganToken::factory()->for($this->penghuni)->create();
        $bagian = PatunganBagian::factory()->for($patungan)->create(['anggota_patungan_id' => $alya->id]);

        $this->actingAs($this->penghuni)
            ->delete(route('patungan.anggota.destroy', $alya))
            ->assertRedirect(route('patungan.anggota.index'))
            ->assertSessionHas('sukses', 'Teman patungan dihapus.');

        // UC-27 A3: baris tetap ada (soft delete), riwayat patungan masih bisa membaca namanya
        $this->assertSoftDeleted($alya);
        $this->assertSame($alya->id, $bagian->fresh()->anggota_patungan_id);
        $this->assertSame('Alya', $bagian->fresh()->anggotaPatungan->nama);

        // Hilang dari daftar dan tidak bisa dibuka lagi lewat ?ubah
        $this->actingAs($this->penghuni)
            ->get(route('patungan.anggota.index'))
            ->assertSee('Belum ada teman patungan');
        $this->actingAs($this->penghuni)
            ->get(route('patungan.anggota.index', ['ubah' => $alya->id]))
            ->assertNotFound();
    }

    public function test_nama_dobel_ditolak(): void
    {
        $this->buatAnggota($this->penghuni, 'Alya', 'A02');

        $this->actingAs($this->penghuni)
            ->post(route('patungan.anggota.store'), ['_form' => 'tambah', 'nama' => 'Alya', 'kamar' => 'B01'])
            ->assertSessionHasErrors(['nama' => 'Nama ini sudah ada di daftar teman patunganmu.']);

        $this->assertDatabaseCount('anggota_patungan', 1);
    }

    public function test_nama_sama_dengan_milik_user_lain_boleh(): void
    {
        $this->buatAnggota(User::factory()->create(), 'Alya', 'A02');

        $this->actingAs($this->penghuni)
            ->post(route('patungan.anggota.store'), ['nama' => 'Alya', 'kamar' => 'A02'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('patungan.anggota.index'));

        $this->assertDatabaseHas('anggota_patungan', ['user_id' => $this->penghuni->id, 'nama' => 'Alya']);
        $this->assertDatabaseCount('anggota_patungan', 2);
    }

    public function test_nama_anggota_terhapus_boleh_dipakai_lagi(): void
    {
        $lama = $this->buatAnggota($this->penghuni, 'Alya', 'A02');
        $lama->delete();

        $this->actingAs($this->penghuni)
            ->post(route('patungan.anggota.store'), ['nama' => 'Alya', 'kamar' => 'A05'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('patungan.anggota.index'));

        // Anggota lama tetap soft delete (tidak dihidupkan lagi), anggota baru dibuat terpisah
        $this->assertSoftDeleted($lama);
        $this->assertSame(1, $this->penghuni->anggotaPatungan()->where('nama', 'Alya')->count());
        $this->assertSame(2, AnggotaPatungan::withTrashed()->where('user_id', $this->penghuni->id)->count());
    }

    public function test_tidak_bisa_akses_anggota_milik_user_lain(): void
    {
        $milikLain = $this->buatAnggota(User::factory()->create(), 'Citra', 'C03');

        $this->actingAs($this->penghuni)
            ->get(route('patungan.anggota.index', ['ubah' => $milikLain->id]))
            ->assertNotFound();

        $this->actingAs($this->penghuni)
            ->put(route('patungan.anggota.update', $milikLain), ['nama' => 'Diubah'])
            ->assertForbidden();

        $this->actingAs($this->penghuni)
            ->delete(route('patungan.anggota.destroy', $milikLain))
            ->assertForbidden();

        $this->assertSame('Citra', $milikLain->fresh()->nama);
        $this->assertNotSoftDeleted($milikLain);
    }
}
