<?php

namespace Tests\Feature;

use App\Models\AlatListrik;
use App\Models\JadwalAlat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JadwalAlatTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    private AlatListrik $kipas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->penghuni = User::factory()->create();
        $this->kipas = AlatListrik::factory()->for($this->penghuni)->create([
            'nama_alat' => 'Kipas', 'daya_watt' => 45, 'jumlah' => 1,
        ]);
    }

    private function dataValid(array $ubahan = []): array
    {
        return [
            '_form' => 'tambah',
            'alat_listrik_id' => $this->kipas->id,
            'hari' => 1,
            'jam_mulai' => '20:00',
            'jam_selesai' => '23:00',
            ...$ubahan,
        ];
    }

    private function buatJadwal(AlatListrik $alat, int $hari, string $mulai, string $selesai): JadwalAlat
    {
        return JadwalAlat::factory()->create([
            'user_id' => $alat->user_id,
            'alat_listrik_id' => $alat->id,
            'hari' => $hari,
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
        ]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $jadwal = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        $this->get(route('jadwal.index'))->assertRedirect(route('login'));
        $this->post(route('jadwal.store'), $this->dataValid())->assertRedirect(route('login'));
        $this->put(route('jadwal.update', $jadwal), $this->dataValid())->assertRedirect(route('login'));
        $this->delete(route('jadwal.destroy', $jadwal))->assertRedirect(route('login'));

        $this->assertDatabaseCount('jadwal_alat', 1);
    }

    public function test_simpan_data_valid(): void
    {
        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid())
            ->assertRedirect(route('jadwal.index'))
            ->assertSessionHas('sukses', 'Jadwal berhasil ditambahkan.');

        // Jam disimpan "HH:MM:SS" dan user_id diambil dari user login
        $this->assertDatabaseHas('jadwal_alat', [
            'user_id' => $this->penghuni->id,
            'alat_listrik_id' => $this->kipas->id,
            'hari' => 1,
            'jam_mulai' => '20:00:00',
            'jam_selesai' => '23:00:00',
        ]);
    }

    public function test_simpan_data_tidak_valid_menampilkan_error(): void
    {
        $this->actingAs($this->penghuni)
            ->from(route('jadwal.index'))
            ->post(route('jadwal.store'), ['_form' => 'tambah'])
            ->assertRedirect(route('jadwal.index'))
            ->assertSessionHasErrors([
                'alat_listrik_id' => 'Kolom alat wajib diisi.',
                'hari' => 'Kolom hari wajib diisi.',
                'jam_mulai' => 'Kolom jam mulai wajib diisi.',
                'jam_selesai' => 'Kolom jam selesai wajib diisi.',
            ])
            ->assertSessionHasInput('_form', 'tambah');

        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid(['hari' => 8, 'jam_mulai' => '25:00', 'jam_selesai' => 'malam']))
            ->assertSessionHasErrors([
                'hari' => 'Pilih hari antara Senin sampai Minggu.',
                'jam_mulai' => 'Jam mulai harus berupa jam, contoh 20:00.',
                'jam_selesai',
            ]);

        $this->assertDatabaseCount('jadwal_alat', 0);
    }

    public function test_tidak_bisa_mengakses_data_user_lain(): void
    {
        $lain = User::factory()->create();
        $alatLain = AlatListrik::factory()->for($lain)->create();
        $jadwalLain = $this->buatJadwal($alatLain, 2, '08:00:00', '10:00:00');

        // Modal ubah untuk jadwal orang lain → 404
        $this->actingAs($this->penghuni)
            ->get(route('jadwal.index', ['ubah' => $jadwalLain->id]))
            ->assertNotFound();

        // Ubah & hapus jadwal orang lain → 403 (data yang dikirim valid untuk penghuni ini)
        $this->actingAs($this->penghuni)
            ->put(route('jadwal.update', $jadwalLain), $this->dataValid(['_form' => 'ubah']))
            ->assertForbidden();
        $this->actingAs($this->penghuni)
            ->delete(route('jadwal.destroy', $jadwalLain))
            ->assertForbidden();

        $this->assertDatabaseHas('jadwal_alat', [
            'id' => $jadwalLain->id,
            'user_id' => $lain->id,
            'alat_listrik_id' => $alatLain->id,
            'jam_mulai' => '08:00:00',
        ]);
    }

    public function test_ubah_jadwal(): void
    {
        $jadwal = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        $this->actingAs($this->penghuni)
            ->put(route('jadwal.update', $jadwal), $this->dataValid(['_form' => 'ubah', 'hari' => 3, 'jam_selesai' => '22:00']))
            ->assertRedirect(route('jadwal.index'))
            ->assertSessionHas('sukses', 'Jadwal berhasil diperbarui.');

        $jadwal->refresh();
        $this->assertSame(3, $jadwal->hari);
        $this->assertSame('20:00:00', $jadwal->jam_mulai);
        $this->assertSame('22:00:00', $jadwal->jam_selesai);
    }

    public function test_ubah_jadwal_tidak_bertabrakan_dengan_dirinya_sendiri(): void
    {
        // Memendekkan 20:00–23:00 jadi 20:00–22:00 tumpang tindih dengan versi lamanya sendiri → tetap boleh
        $jadwal = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        $this->actingAs($this->penghuni)
            ->put(route('jadwal.update', $jadwal), $this->dataValid(['_form' => 'ubah', 'jam_selesai' => '22:00']))
            ->assertSessionHasNoErrors();

        $this->assertSame('22:00:00', $jadwal->refresh()->jam_selesai);
    }

    public function test_ubah_jadwal_tidak_valid_kembali_ke_modal_ubah(): void
    {
        $jadwal = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');
        $halamanUbah = route('jadwal.index', ['ubah' => $jadwal->id]);

        $this->actingAs($this->penghuni)
            ->from($halamanUbah)
            ->put(route('jadwal.update', $jadwal), $this->dataValid(['_form' => 'ubah', 'jam_selesai' => '19:00']))
            ->assertRedirect($halamanUbah)
            ->assertSessionHasErrors('jam_selesai')
            ->assertSessionHasInput('_form', 'ubah');

        $this->assertSame('23:00:00', $jadwal->refresh()->jam_selesai);
    }

    public function test_hapus_jadwal(): void
    {
        $jadwal = $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        $this->actingAs($this->penghuni)
            ->delete(route('jadwal.destroy', $jadwal))
            ->assertRedirect(route('jadwal.index'))
            ->assertSessionHas('sukses', 'Jadwal dihapus.');

        $this->assertModelMissing($jadwal);
        $this->assertModelExists($this->kipas); // alatnya tidak ikut terhapus
    }

    public function test_jam_selesai_sebelum_jam_mulai_ditolak(): void
    {
        $pesan = 'Jam selesai harus setelah jam mulai di hari yang sama. Jadwal yang melewati tengah malam belum didukung, jadi pisahkan menjadi dua jadwal (mis. 22:00–23:59 dan 00:00–02:00 hari berikutnya).';

        // Melewati tengah malam (22:00–02:00), jam sama, dan jam selesai lebih awal → semua ditolak
        foreach ([['22:00', '02:00'], ['20:00', '20:00'], ['21:00', '20:30']] as [$mulai, $selesai]) {
            $this->actingAs($this->penghuni)
                ->post(route('jadwal.store'), $this->dataValid(['jam_mulai' => $mulai, 'jam_selesai' => $selesai]))
                ->assertSessionHasErrors(['jam_selesai' => $pesan]);
        }

        $this->assertDatabaseCount('jadwal_alat', 0);
    }

    public function test_jadwal_bertabrakan_ditolak(): void
    {
        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');

        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid(['jam_mulai' => '22:00', 'jam_selesai' => '23:30']))
            ->assertSessionHasErrors(['jam_mulai' => 'Jadwal bertabrakan dengan jadwal Kipas hari Senin 20:00–23:00.'])
            ->assertSessionHasInput('_form', 'tambah');

        $this->assertDatabaseCount('jadwal_alat', 1);
    }

    public function test_jadwal_bersambung_dan_alat_lain_boleh(): void
    {
        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');
        $lampu = AlatListrik::factory()->for($this->penghuni)->create();

        // Bersambung: Senin 23:00–23:30 alat yang sama
        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid(['jam_mulai' => '23:00', 'jam_selesai' => '23:30']))
            ->assertSessionHasNoErrors();
        // Jam sama, alat lain
        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid(['alat_listrik_id' => $lampu->id, 'jam_mulai' => '22:00', 'jam_selesai' => '23:30']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('jadwal_alat', 3);
    }

    public function test_jadwal_alat_yang_dihapus_tidak_ikut_dicek_tabrakan(): void
    {
        $this->buatJadwal($this->kipas, 1, '20:00:00', '23:00:00');
        $this->kipas->delete();
        $kipasBaru = AlatListrik::factory()->for($this->penghuni)->create(['nama_alat' => 'Kipas']);

        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid(['alat_listrik_id' => $kipasBaru->id]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('jadwal_alat', 2); // jadwal alat yang dihapus tetap tersimpan
    }

    public function test_alat_user_lain_ditolak(): void
    {
        $alatLain = AlatListrik::factory()->for(User::factory())->create();

        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid(['alat_listrik_id' => $alatLain->id]))
            ->assertSessionHasErrors(['alat_listrik_id' => 'alat yang dipilih tidak valid.']);

        // Alat sendiri yang sudah dihapus juga ditolak
        $this->kipas->delete();
        $this->actingAs($this->penghuni)
            ->post(route('jadwal.store'), $this->dataValid())
            ->assertSessionHasErrors('alat_listrik_id');

        // Memindahkan jadwal sendiri ke alat orang lain lewat ubah juga ditolak
        $alatAktif = AlatListrik::factory()->for($this->penghuni)->create();
        $jadwal = $this->buatJadwal($alatAktif, 1, '20:00:00', '23:00:00');
        $this->actingAs($this->penghuni)
            ->put(route('jadwal.update', $jadwal), $this->dataValid(['_form' => 'ubah', 'alat_listrik_id' => $alatLain->id]))
            ->assertSessionHasErrors('alat_listrik_id');

        $this->assertSame($alatAktif->id, $jadwal->refresh()->alat_listrik_id);
        $this->assertDatabaseCount('jadwal_alat', 1);
    }
}
