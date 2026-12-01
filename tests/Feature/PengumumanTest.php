<?php

namespace Tests\Feature;

use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** PBI 29 — Kelola Pengumuman (admin) + kartu pengumuman aktif di Dashboard. "Hari ini" = 15 Okt 2026. */
class PengumumanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 10:00:00');
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create(['name' => 'Admin WattKost']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $atribut */
    private function buatPengumuman(array $atribut = []): Pengumuman
    {
        return Pengumuman::factory()->create(['dibuat_oleh' => $this->admin->id, ...$atribut]);
    }

    /** @return array<string, string|null> */
    private function dataValid(): array
    {
        return [
            'judul' => 'Pemadaman Sabtu',
            'isi' => 'Listrik padam Sabtu 17 Okt pukul 09.00–12.00 untuk perawatan gardu.',
            'tampil_mulai' => '2026-10-15',
            'tampil_sampai' => '2026-10-17',
        ];
    }

    // ---------- Akses ----------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $pengumuman = $this->buatPengumuman();

        $this->get(route('admin.pengumuman.index'))->assertRedirect(route('login'));
        $this->post(route('admin.pengumuman.store'), $this->dataValid())->assertRedirect(route('login'));
        $this->put(route('admin.pengumuman.update', $pengumuman), $this->dataValid())->assertRedirect(route('login'));
        $this->delete(route('admin.pengumuman.destroy', $pengumuman))->assertRedirect(route('login'));

        $this->assertDatabaseCount('pengumuman', 1);
    }

    public function test_penghuni_tidak_bisa_membuka_halaman_kelola(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.pengumuman.index'))
            ->assertForbidden();
    }

    /** Pengganti skenario "data user lain": pengumuman milik admin, penghuni → 403 untuk semua aksi. */
    public function test_penghuni_tidak_bisa_menambah_mengubah_menghapus(): void
    {
        $pengumuman = $this->buatPengumuman(['judul' => 'Judul asli']);
        $penghuni = User::factory()->create();

        $this->actingAs($penghuni)->post(route('admin.pengumuman.store'), $this->dataValid())->assertForbidden();
        $this->actingAs($penghuni)->put(route('admin.pengumuman.update', $pengumuman), $this->dataValid())->assertForbidden();
        $this->actingAs($penghuni)->delete(route('admin.pengumuman.destroy', $pengumuman))->assertForbidden();

        $this->assertDatabaseCount('pengumuman', 1);
        $this->assertDatabaseHas('pengumuman', ['id' => $pengumuman->id, 'judul' => 'Judul asli']);
    }

    // ---------- Lihat ----------

    public function test_admin_melihat_daftar_dengan_status(): void
    {
        $this->buatPengumuman(['judul' => 'Pemadaman bergilir', 'tampil_mulai' => '2026-10-14', 'tampil_sampai' => '2026-10-16']);
        $this->buatPengumuman(['judul' => 'Libur akhir tahun', 'tampil_mulai' => '2026-12-20', 'tampil_sampai' => '2026-12-31']);
        $this->buatPengumuman(['judul' => 'Pemeliharaan server', 'tampil_mulai' => '2026-10-01', 'tampil_sampai' => '2026-10-10']);
        $this->buatPengumuman(['judul' => 'Tarif triwulan IV', 'tampil_mulai' => '2026-10-01', 'tampil_sampai' => null]);

        // urut tampil_mulai terbaru: Libur (20 Des), Pemadaman (14 Okt), lalu dua yang mulai 1 Okt (id terbaru dulu)
        $this->actingAs($this->admin)
            ->get(route('admin.pengumuman.index'))
            ->assertOk()
            ->assertViewIs('admin.pengumuman.index')
            ->assertSeeInOrder([
                'Libur akhir tahun', '20 Des 2026 – 31 Des 2026', 'Terjadwal', 'Admin WattKost',
                'Pemadaman bergilir', '14 Okt 2026 – 16 Okt 2026', 'Aktif',
                'Tarif triwulan IV', '01 Okt 2026 –', 'seterusnya', 'Aktif',
                'Pemeliharaan server', '01 Okt 2026 – 10 Okt 2026', 'Berakhir',
            ]);
    }

    public function test_halaman_kosong_menampilkan_empty_state(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.pengumuman.index'))
            ->assertOk()
            ->assertSee('Belum ada pengumuman');
    }

    public function test_daftar_dipaginasi_10_per_halaman(): void
    {
        $this->buatPengumuman(['judul' => 'Pengumuman paling lama', 'tampil_mulai' => '2026-09-01']);
        foreach (range(1, 10) as $i) {
            $this->buatPengumuman(['judul' => "Pengumuman baru {$i}", 'tampil_mulai' => Carbon::parse('2026-10-01')->addDays($i)]);
        }

        $this->actingAs($this->admin)->get(route('admin.pengumuman.index'))
            ->assertSee('Pengumuman baru 10')
            ->assertDontSee('Pengumuman paling lama')
            ->assertSee('Berikutnya');

        $this->actingAs($this->admin)->get(route('admin.pengumuman.index', ['page' => 2]))
            ->assertSee('Pengumuman paling lama')
            ->assertDontSee('Pengumuman baru 10');
    }

    public function test_parameter_ubah_membuka_modal_ubah_dan_id_tidak_ada_404(): void
    {
        $pengumuman = $this->buatPengumuman(['judul' => 'Pemadaman bergilir', 'tampil_mulai' => '2026-10-14', 'tampil_sampai' => '2026-10-16']);

        $this->actingAs($this->admin)->get(route('admin.pengumuman.index', ['ubah' => $pengumuman->id]))
            ->assertOk()
            ->assertSee('Ubah Pengumuman')
            ->assertSee('value="2026-10-14"', false)
            ->assertSee('value="2026-10-16"', false);

        $this->actingAs($this->admin)->get(route('admin.pengumuman.index', ['ubah' => 9999]))->assertNotFound();
    }

    // ---------- Tambah ----------

    public function test_tambah_pengumuman_valid(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pengumuman.store'), $this->dataValid())
            ->assertRedirect(route('admin.pengumuman.index'))
            ->assertSessionHas('sukses', 'Pengumuman berhasil ditambahkan.');

        $pengumuman = Pengumuman::sole();
        $this->assertSame('Pemadaman Sabtu', $pengumuman->judul);
        $this->assertSame('2026-10-15', $pengumuman->tampil_mulai->toDateString());
        $this->assertSame('2026-10-17', $pengumuman->tampil_sampai->toDateString());
        $this->assertSame($this->admin->id, $pengumuman->dibuat_oleh);
    }

    public function test_tambah_tanpa_tampil_sampai_berarti_tampil_terus(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pengumuman.store'), [...$this->dataValid(), 'tampil_sampai' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull(Pengumuman::sole()->tampil_sampai);
    }

    public function test_dibuat_oleh_dari_form_diabaikan(): void
    {
        $adminLain = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.pengumuman.store'), [...$this->dataValid(), 'dibuat_oleh' => $adminLain->id]);

        $this->assertSame($this->admin->id, Pengumuman::sole()->dibuat_oleh);
    }

    public function test_tambah_tidak_valid_judul_isi_tanggal_kosong(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.pengumuman.index'))
            ->post(route('admin.pengumuman.store'), ['judul' => '', 'isi' => '', 'tampil_mulai' => '', '_form' => 'tambah'])
            ->assertRedirect(route('admin.pengumuman.index'))
            ->assertSessionHasErrors([
                'judul' => 'Kolom judul wajib diisi.',
                'isi' => 'Kolom isi pengumuman wajib diisi.',
                'tampil_mulai' => 'Kolom tampil mulai wajib diisi.',
            ]);

        $this->assertDatabaseCount('pengumuman', 0);
    }

    public function test_tambah_tidak_valid_tampil_sampai_sebelum_mulai(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pengumuman.store'), [...$this->dataValid(), 'tampil_mulai' => '2026-10-17', 'tampil_sampai' => '2026-10-15'])
            ->assertSessionHasErrors(['tampil_sampai' => 'Tanggal tampil sampai tidak boleh sebelum tanggal tampil mulai.']);

        $this->assertDatabaseCount('pengumuman', 0);
    }

    public function test_tambah_tidak_valid_judul_terlalu_panjang(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pengumuman.store'), [...$this->dataValid(), 'judul' => str_repeat('a', 151)])
            ->assertSessionHasErrors('judul');

        $this->assertDatabaseCount('pengumuman', 0);
    }

    public function test_gagal_validasi_modal_tambah_terbuka_lagi_dengan_pesan(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.pengumuman.index'))
            ->followingRedirects()
            ->post(route('admin.pengumuman.store'), [...$this->dataValid(), 'tampil_mulai' => '2026-10-17', 'tampil_sampai' => '2026-10-15', '_form' => 'tambah'])
            ->assertOk()
            ->assertSee('Tanggal tampil sampai tidak boleh sebelum tanggal tampil mulai.');
    }

    // ---------- Ubah ----------

    public function test_ubah_pengumuman(): void
    {
        $pengumuman = $this->buatPengumuman(['judul' => 'Judul lama', 'tampil_mulai' => '2026-10-01', 'tampil_sampai' => null]);
        $adminLain = User::factory()->admin()->create();

        $this->actingAs($adminLain)
            ->put(route('admin.pengumuman.update', $pengumuman), [...$this->dataValid(), 'judul' => 'Judul baru'])
            ->assertRedirect(route('admin.pengumuman.index'))
            ->assertSessionHas('sukses', 'Pengumuman berhasil diperbarui.');

        $pengumuman->refresh();
        $this->assertSame('Judul baru', $pengumuman->judul);
        $this->assertSame('2026-10-17', $pengumuman->tampil_sampai->toDateString());
        $this->assertSame($this->admin->id, $pengumuman->dibuat_oleh, 'Pembuat tidak berubah walau diubah admin lain');
        $this->assertDatabaseCount('pengumuman', 1);
    }

    public function test_ubah_tidak_valid_data_lama_tetap(): void
    {
        $pengumuman = $this->buatPengumuman(['judul' => 'Judul lama']);

        $this->actingAs($this->admin)
            ->put(route('admin.pengumuman.update', $pengumuman), [...$this->dataValid(), 'judul' => ''])
            ->assertSessionHasErrors('judul');

        $this->assertSame('Judul lama', $pengumuman->refresh()->judul);
    }

    public function test_ubah_pengumuman_yang_tidak_ada_404(): void
    {
        $this->actingAs($this->admin)->put(route('admin.pengumuman.update', 9999), $this->dataValid())->assertNotFound();
    }

    // ---------- Hapus ----------

    public function test_hapus_pengumuman(): void
    {
        $dihapus = $this->buatPengumuman(['judul' => 'Dihapus']);
        $tetap = $this->buatPengumuman(['judul' => 'Tetap ada']);

        $this->actingAs($this->admin)
            ->delete(route('admin.pengumuman.destroy', $dihapus))
            ->assertRedirect(route('admin.pengumuman.index'))
            ->assertSessionHas('sukses', 'Pengumuman dihapus.');

        $this->assertDatabaseMissing('pengumuman', ['id' => $dihapus->id]);
        $this->assertDatabaseHas('pengumuman', ['id' => $tetap->id]);
    }

    // ---------- Kartu pengumuman aktif (Dashboard) ----------

    public function test_partial_menampilkan_pengumuman_aktif_saja(): void
    {
        $this->buatPengumuman(['judul' => 'Pemadaman bergilir', 'isi' => 'Padam 14–16 Okt.', 'tampil_mulai' => '2026-10-14', 'tampil_sampai' => '2026-10-16']);
        $this->buatPengumuman(['judul' => 'Tarif triwulan IV', 'tampil_mulai' => '2026-10-01', 'tampil_sampai' => null]);
        $this->buatPengumuman(['judul' => 'Libur akhir tahun', 'tampil_mulai' => '2026-12-20', 'tampil_sampai' => '2026-12-31']);
        $this->buatPengumuman(['judul' => 'Pemeliharaan server', 'tampil_mulai' => '2026-10-01', 'tampil_sampai' => '2026-10-10']);

        $this->view('pengumuman._daftar-aktif')
            ->assertSee('Pengumuman')
            ->assertSeeInOrder(['Pemadaman bergilir', 'Padam 14–16 Okt.', 'Tarif triwulan IV'])
            ->assertDontSee('Libur akhir tahun')
            ->assertDontSee('Pemeliharaan server');
    }

    public function test_partial_maksimal_3_pengumuman(): void
    {
        foreach (range(1, 4) as $i) {
            $this->buatPengumuman(['judul' => "Info nomor {$i}", 'tampil_mulai' => "2026-10-0{$i}"]);
        }

        $this->view('pengumuman._daftar-aktif')
            ->assertSeeInOrder(['Info nomor 4', 'Info nomor 3', 'Info nomor 2'])
            ->assertDontSee('Info nomor 1');
    }

    public function test_partial_tidak_dirender_kalau_tidak_ada_pengumuman_aktif(): void
    {
        $this->buatPengumuman(['judul' => 'Pemeliharaan server', 'tampil_mulai' => '2026-10-01', 'tampil_sampai' => '2026-10-10']);

        $this->assertSame('', trim((string) $this->view('pengumuman._daftar-aktif')));
    }

    /** Jalan setelah PBI 10 (route `dashboard`) ada di develop; sebelum itu dilewati. */
    public function test_dashboard_menampilkan_pengumuman_aktif_saja(): void
    {
        if (! Route::has('dashboard')) {
            $this->markTestSkipped('Route dashboard (PBI 10) belum ada di branch ini.');
        }

        $this->buatPengumuman(['judul' => 'Pemadaman bergilir', 'tampil_mulai' => '2026-10-14', 'tampil_sampai' => '2026-10-16']);
        $this->buatPengumuman(['judul' => 'Pemeliharaan server', 'tampil_mulai' => '2026-10-01', 'tampil_sampai' => '2026-10-10']);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-pengumuman-aktif', false)
            ->assertSee('Pemadaman bergilir')
            ->assertDontSee('Pemeliharaan server');
    }

    public function test_dashboard_tanpa_pengumuman_aktif_tidak_menampilkan_kartu(): void
    {
        if (! Route::has('dashboard')) {
            $this->markTestSkipped('Route dashboard (PBI 10) belum ada di branch ini.');
        }

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-pengumuman-aktif', false);
    }
}
