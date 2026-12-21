<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** PBI 30 — Kelola FAQ (admin). Halaman penghuni ada di BantuanTest. */
class FaqTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
    }

    /** @return array<string, mixed> */
    private function dataValid(): array
    {
        return [
            'pertanyaan' => 'Kapan token perlu dibeli?',
            'jawaban' => 'Belilah token saat prediksi menunjukkan sisa 3 hari.',
            'urutan' => 5,
        ];
    }

    // ---------- Akses ----------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $faq = Faq::factory()->create();

        $this->get(route('admin.faq.index'))->assertRedirect(route('login'));
        $this->post(route('admin.faq.store'), $this->dataValid())->assertRedirect(route('login'));
        $this->put(route('admin.faq.update', $faq), $this->dataValid())->assertRedirect(route('login'));
        $this->delete(route('admin.faq.destroy', $faq))->assertRedirect(route('login'));

        $this->assertDatabaseCount('faq', 1);
    }

    public function test_penghuni_tidak_bisa_membuka_halaman_admin(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.faq.index'))
            ->assertForbidden();
    }

    /** Pengganti skenario "data user lain": FAQ milik admin, penghuni → 403 untuk semua aksi. */
    public function test_penghuni_tidak_bisa_menambah_mengubah_menghapus_faq(): void
    {
        $faq = Faq::factory()->create(['pertanyaan' => 'Pertanyaan asli?']);
        $penghuni = User::factory()->create();

        $this->actingAs($penghuni)->post(route('admin.faq.store'), $this->dataValid())->assertForbidden();
        $this->actingAs($penghuni)->put(route('admin.faq.update', $faq), $this->dataValid())->assertForbidden();
        $this->actingAs($penghuni)->delete(route('admin.faq.destroy', $faq))->assertForbidden();

        $this->assertDatabaseCount('faq', 1);
        $this->assertDatabaseHas('faq', ['id' => $faq->id, 'pertanyaan' => 'Pertanyaan asli?']);
    }

    // ---------- Lihat & cari ----------

    public function test_admin_melihat_daftar_dengan_potongan_jawaban_80_karakter(): void
    {
        $jawabanPanjang = str_repeat('Buka menu Pemakaian Harian lalu isi jam. ', 5);
        Faq::factory()->create(['pertanyaan' => 'Bagaimana mencatat pemakaian?', 'jawaban' => $jawabanPanjang, 'urutan' => 7]);

        $this->actingAs($this->admin)
            ->get(route('admin.faq.index'))
            ->assertOk()
            ->assertSee('Bagaimana mencatat pemakaian?')
            ->assertSee(Str::limit($jawabanPanjang, 80))
            ->assertDontSee(trim($jawabanPanjang))
            ->assertSee('7');
    }

    public function test_daftar_urut_berdasarkan_urutan(): void
    {
        Faq::factory()->create(['pertanyaan' => 'FAQ urutan dua?', 'urutan' => 2]);
        Faq::factory()->create(['pertanyaan' => 'FAQ urutan nol?', 'urutan' => 0]);

        $this->actingAs($this->admin)
            ->get(route('admin.faq.index'))
            ->assertSeeInOrder(['FAQ urutan nol?', 'FAQ urutan dua?']);
    }

    public function test_halaman_kosong_menampilkan_empty_state(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.faq.index'))
            ->assertOk()
            ->assertSee('Belum ada FAQ');
    }

    public function test_cari_di_pertanyaan_dan_jawaban(): void
    {
        Faq::factory()->create(['pertanyaan' => 'Bagaimana mengisi tarif listrik?', 'jawaban' => 'Lewat Profil Kost.']);
        Faq::factory()->create(['pertanyaan' => 'Apa itu golongan?', 'jawaban' => 'Golongan menentukan TARIF per kWh.']);
        Faq::factory()->create(['pertanyaan' => 'Apa arti prediksi token?', 'jawaban' => 'Perkiraan tanggal habis.']);

        $this->actingAs($this->admin)
            ->get(route('admin.faq.index', ['q' => 'tarif']))
            ->assertOk()
            ->assertSee('Bagaimana mengisi tarif listrik?')
            ->assertSee('Apa itu golongan?')
            ->assertDontSee('Apa arti prediksi token?');
    }

    public function test_cari_tanpa_hasil_menampilkan_pesan_tidak_ditemukan(): void
    {
        Faq::factory()->create();

        $this->actingAs($this->admin)
            ->get(route('admin.faq.index', ['q' => 'tidak-ada-kata-ini']))
            ->assertOk()
            ->assertSee('FAQ tidak ditemukan');
    }

    public function test_q_berupa_array_dialihkan_bukan_error(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.faq.index').'?q[]=x&page=2')
            ->assertRedirect(route('admin.faq.index', ['page' => 2]));
    }

    public function test_daftar_dipaginasi_10_per_halaman(): void
    {
        Faq::factory()->count(10)->sequence(fn ($s) => ['pertanyaan' => "FAQ nomor {$s->index}?", 'urutan' => 1])->create();
        Faq::factory()->create(['pertanyaan' => 'FAQ paling akhir?', 'urutan' => 99]);

        $this->actingAs($this->admin)->get(route('admin.faq.index'))
            ->assertOk()
            ->assertDontSee('FAQ paling akhir?')
            ->assertSee('Halaman 1 dari 2');

        $this->actingAs($this->admin)->get(route('admin.faq.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('FAQ paling akhir?');
    }

    // ---------- Tambah ----------

    public function test_tambah_faq_valid(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.faq.store'), $this->dataValid())
            ->assertRedirect(route('admin.faq.index'))
            ->assertSessionHas('sukses', 'FAQ berhasil ditambahkan.');

        $this->assertDatabaseHas('faq', ['pertanyaan' => 'Kapan token perlu dibeli?', 'urutan' => 5]);
    }

    public function test_tambah_tanpa_urutan_disimpan_nol(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.faq.store'), [...$this->dataValid(), 'urutan' => ''])
            ->assertRedirect(route('admin.faq.index'));

        $this->assertDatabaseHas('faq', ['pertanyaan' => 'Kapan token perlu dibeli?', 'urutan' => 0]);
    }

    public function test_tambah_tidak_valid_menampilkan_error(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.faq.index'))
            ->post(route('admin.faq.store'), ['_form' => 'tambah', 'pertanyaan' => '', 'jawaban' => 'Ada jawaban.', 'urutan' => -1])
            ->assertRedirect(route('admin.faq.index'))
            ->assertSessionHasErrors(['pertanyaan', 'urutan'])
            ->assertSessionHasInput('_form', 'tambah');

        $this->assertDatabaseCount('faq', 0);
    }

    public function test_tambah_melebihi_batas_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.faq.store'), [
                'pertanyaan' => str_repeat('a', 256),
                'jawaban' => str_repeat('b', 5001),
                'urutan' => 1000,
            ])
            ->assertSessionHasErrors(['pertanyaan', 'jawaban', 'urutan']);

        $this->assertDatabaseCount('faq', 0);
    }

    // ---------- Ubah ----------

    public function test_ubah_membuka_modal_berisi_data(): void
    {
        $faq = Faq::factory()->create(['pertanyaan' => 'Pertanyaan lama?']);

        $this->actingAs($this->admin)
            ->get(route('admin.faq.index', ['ubah' => $faq->id]))
            ->assertOk()
            ->assertSee('Ubah FAQ')
            ->assertSee(route('admin.faq.update', $faq), false)
            ->assertSee('value="Pertanyaan lama?"', false);
    }

    public function test_ubah_id_yang_tidak_ada_404(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.faq.index', ['ubah' => 999]))
            ->assertNotFound();
    }

    public function test_ubah_faq_valid(): void
    {
        $faq = Faq::factory()->create(['pertanyaan' => 'Pertanyaan lama?', 'urutan' => 1]);

        $this->actingAs($this->admin)
            ->put(route('admin.faq.update', $faq), [...$this->dataValid(), 'pertanyaan' => 'Pertanyaan baru?'])
            ->assertRedirect(route('admin.faq.index'))
            ->assertSessionHas('sukses', 'FAQ berhasil diperbarui.');

        $this->assertDatabaseHas('faq', ['id' => $faq->id, 'pertanyaan' => 'Pertanyaan baru?', 'urutan' => 5]);
    }

    public function test_ubah_tidak_valid_membuka_kembali_modal_ubah(): void
    {
        $faq = Faq::factory()->create(['pertanyaan' => 'Pertanyaan lama?']);
        $halamanUbah = route('admin.faq.index', ['ubah' => $faq->id]);

        $this->actingAs($this->admin)
            ->from($halamanUbah)
            ->put(route('admin.faq.update', $faq), ['_form' => 'ubah', 'pertanyaan' => 'Baru?', 'jawaban' => ''])
            ->assertRedirect($halamanUbah)
            ->assertSessionHasErrors('jawaban')
            ->assertSessionHasInput('_form', 'ubah');

        $this->assertDatabaseHas('faq', ['id' => $faq->id, 'pertanyaan' => 'Pertanyaan lama?']);
    }

    // ---------- Hapus ----------

    public function test_hapus_faq(): void
    {
        $faq = Faq::factory()->create();

        $this->actingAs($this->admin)
            ->delete(route('admin.faq.destroy', $faq))
            ->assertRedirect(route('admin.faq.index'))
            ->assertSessionHas('sukses', 'FAQ dihapus.');

        $this->assertDatabaseMissing('faq', ['id' => $faq->id]);
    }

    public function test_ubah_atau_hapus_faq_yang_sudah_dihapus_404(): void
    {
        $faq = Faq::factory()->create();
        $faq->delete();

        $this->actingAs($this->admin)->put(route('admin.faq.update', $faq), $this->dataValid())->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.faq.destroy', $faq))->assertNotFound();
    }

    // ---------- Menu ----------

    public function test_menu_faq_muncul_untuk_admin(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.faq.index'))
            ->assertSee('href="'.route('admin.faq.index').'"', false);
    }
}
