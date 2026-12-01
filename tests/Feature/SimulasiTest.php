<?php

namespace Tests\Feature;

use App\Models\AlatListrik;
use App\Models\PemakaianHarian;
use App\Models\ProfilKost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PBI 16 Simulasi Hemat. Data contoh PBI-03: Kipas 45 W, 8 + 6 jam di Okt 2026 (rata 7), tarif 1.444,70. */
class SimulasiTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    private AlatListrik $kipas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->penghuni = User::factory()->create();
        ProfilKost::factory()->for($this->penghuni)->create(['tarif_per_kwh' => 1444.70]);
        $this->kipas = AlatListrik::factory()->for($this->penghuni)->create([
            'nama_alat' => 'Kipas', 'daya_watt' => 45, 'jumlah' => 1,
        ]);

        foreach (['2026-10-01' => 8, '2026-10-02' => 6] as $tanggal => $jam) {
            PemakaianHarian::factory()->create([
                'alat_listrik_id' => $this->kipas->id, 'tanggal' => $tanggal, 'jam_pakai' => $jam,
            ]);
        }
    }

    /** @param  array<string, mixed>  $query */
    private function buka(array $query = [], ?User $sebagai = null)
    {
        return $this->actingAs($sebagai ?? $this->penghuni)->get(route('simulasi.index', $query));
    }

    /** Jalan masuk ke halaman simulasi: tombol di header Estimasi Konsumsi (harian & bulanan) dan Jadwal Alat. */
    public function test_halaman_konsumsi_dan_jadwal_punya_tautan_ke_simulasi(): void
    {
        $halaman = [
            route('konsumsi.index', ['periode' => 'harian']),
            route('konsumsi.index', ['periode' => 'bulanan']),
            route('jadwal.index'),
        ];

        foreach ($halaman as $url) {
            $this->actingAs($this->penghuni)->get($url)
                ->assertOk()
                ->assertSee('href="'.route('simulasi.index').'"', false)
                ->assertSee('Coba Simulasi Hemat');
        }
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('simulasi.index'))->assertRedirect(route('login'));
    }

    public function test_halaman_tampil_hanya_form_tanpa_alat_dipilih(): void
    {
        $this->buka()
            ->assertOk()
            ->assertSee('Parameter Simulasi')
            ->assertSee('Kipas (45 W)')
            ->assertSee('Pilih alat untuk mulai')
            ->assertDontSee('id="kartu-hemat"', false);
    }

    public function test_hitung_simulasi_valid(): void
    {
        $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => 2, 'bulan' => '2026-10'])
            ->assertOk()
            ->assertSessionHasNoErrors()
            ->assertSee('id="kartu-sebelum"', false)
            ->assertSee('id="kartu-sesudah"', false)
            ->assertSee('id="kartu-hemat"', false)
            ->assertSeeInOrder(['Sebelum', '7,0 jam', '9,77 kWh', 'Rp14.107'])
            ->assertSeeInOrder(['Sesudah', '5,0 jam', '6,98 kWh', 'Rp10.077'])
            ->assertSeeInOrder(['Potensi Hemat per Bulan', '2,79 kWh', 'Hemat Rp4.030 per bulan']);
    }

    public function test_kurangi_jam_di_luar_0_sampai_24_ditolak(): void
    {
        foreach ([-1, 25] as $jam) {
            $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => $jam])
                ->assertRedirect(route('simulasi.index'))
                ->assertSessionHasErrors(['kurangi_jam' => 'Pengurangan jam harus antara 0 sampai 24 jam.']);
        }

        // Setelah redirect: pesan error tampil di form dan alat yang dipilih tetap terpilih (old input)
        $this->actingAs($this->penghuni)->followingRedirects()
            ->get(route('simulasi.index', ['alat' => $this->kipas->id, 'kurangi_jam' => 25]))
            ->assertOk()
            ->assertSee('Pengurangan jam harus antara 0 sampai 24 jam.')
            ->assertSee('value="25"', false)
            ->assertSee('<option value="'.$this->kipas->id.'" selected', false);
    }

    public function test_kurangi_jam_bukan_kelipatan_setengah_ditolak(): void
    {
        $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => 1.3])
            ->assertRedirect(route('simulasi.index'))
            ->assertSessionHasErrors(['kurangi_jam' => 'Pengurangan jam harus kelipatan 0,5 jam.']);
    }

    public function test_alat_dipilih_tapi_kurangi_jam_kosong_ditolak(): void
    {
        $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => ''])
            ->assertRedirect(route('simulasi.index'))
            ->assertSessionHasErrors(['kurangi_jam' => 'Isi pengurangan jam per hari.']);
    }

    public function test_tanpa_alat_kurangi_jam_kosong_tidak_error(): void
    {
        // Form dikirim tanpa memilih alat: cukup tampil form lagi, bukan error
        $this->buka(['alat' => '', 'kurangi_jam' => ''])
            ->assertOk()
            ->assertSessionHasNoErrors();
    }

    public function test_alat_user_lain_ditolak(): void
    {
        $alatOrangLain = AlatListrik::factory()->create(['nama_alat' => 'AC Tetangga']);

        $this->buka(['alat' => $alatOrangLain->id, 'kurangi_jam' => 2])
            ->assertRedirect(route('simulasi.index'))
            ->assertSessionHasErrors('alat');

        // Alat orang lain juga tidak muncul di pilihan
        $this->buka()->assertDontSee('AC Tetangga');
    }

    public function test_alat_terhapus_ditolak(): void
    {
        $this->kipas->delete();

        $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => 2])
            ->assertRedirect(route('simulasi.index'))
            ->assertSessionHasErrors('alat');
    }

    public function test_bulan_format_salah_ditolak(): void
    {
        $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => 2, 'bulan' => '10-2026'])
            ->assertSessionHasErrors('bulan');
    }

    public function test_tanpa_alat_tampil_empty_state(): void
    {
        $penghuniBaru = User::factory()->create();

        $this->buka([], $penghuniBaru)
            ->assertOk()
            ->assertSee('Belum ada alat listrik')
            ->assertSee(route('alat.index'))
            ->assertDontSee('Parameter Simulasi');
    }

    public function test_alat_tanpa_catatan_tampil_pesan(): void
    {
        // A2: Kipas punya catatan Oktober, tidak di September
        $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => 2, 'bulan' => '2026-09'])
            ->assertOk()
            ->assertSee('Alat ini belum punya catatan pemakaian September 2026')
            ->assertDontSee('id="kartu-hemat"', false);
    }

    public function test_tanpa_profil_biaya_strip(): void
    {
        // A3: tarif kosong → biaya "—", kWh tetap tampil
        $this->penghuni->profilKost()->delete();

        $this->buka(['alat' => $this->kipas->id, 'kurangi_jam' => 2, 'bulan' => '2026-10'])
            ->assertOk()
            ->assertSeeInOrder(['Biaya per bulan', '—'])
            ->assertSee('2,79 kWh')
            ->assertSee('Isi tarif di Profil Kost')
            ->assertDontSee('Rp14.107');
    }
}
