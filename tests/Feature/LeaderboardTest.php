<?php

namespace Tests\Feature;

use App\Models\PesertaTantangan;
use App\Models\Tantangan;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * PBI 21 — Leaderboard. "Hari ini" = Kamis 15 Okt 2026 (Senin minggu ini 12 Okt). Contoh angka sama dengan
 * LeaderboardServiceTest: A 250 (10 Okt) + 100 (1 Okt), B 250 (12 Okt), C 250 (14 Sep), D = penonton 100 (13 Okt).
 *
 * Pemetaan 5 skenario wajib KONVENSI (halaman ini hanya baca, tidak ada simpan):
 * tamu → login · halaman tampil · "input valid" = periode minggu/bulan/semua ·
 * "input tidak valid" = periode di luar daftar dianggap bulan · "data user lain" = nama asli & email tidak tampil.
 */
class LeaderboardTest extends TestCase
{
    use RefreshDatabase;

    private User $a;

    private User $b;

    private User $c;

    private User $d;

    private LeaderboardService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow('2026-10-15 10:00:00');
        $this->service = app(LeaderboardService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ---------- Akses ----------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('leaderboard.index'))->assertRedirect(route('login'));
        $this->get(route('leaderboard.index', ['periode' => 'semua']))->assertRedirect(route('login'));
    }

    // ---------- Lihat ----------

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $this->siapkanContoh();

        $this->actingAs($this->d)
            ->get(route('leaderboard.index'))
            ->assertOk()
            ->assertViewHas('hasil', fn ($hasil) => $hasil->periode === 'bulan')
            ->assertSee(['Minggu', 'Bulan', 'Semua', '← Tantangan'])
            ->assertSee('Nama disamarkan untuk menjaga privasi.')
            ->assertSee(['Peringkat', 'Nama', 'Tantangan berhasil', 'Poin'])
            ->assertSee('data-podium', false)
            ->assertSee('350 poin')
            ->assertSee('2 tantangan berhasil')
            // Baris "Saya" disorot & ditebalkan, tepat satu
            ->assertSee('data-sorot data-saya', false)
            ->assertSeeInOrder([$this->service->namaSamaran($this->a), $this->service->namaSamaran($this->b), 'Saya'])
            ->assertDontSee('Kamu belum punya poin di periode ini.');
    }

    // ---------- Input periode (pengganti "simpan valid / tidak valid") ----------

    public function test_periode_minggu_bulan_semua(): void
    {
        $this->siapkanContoh();
        $this->actingAs($this->d);
        [$a, $b, $c] = [$this->samaran($this->a), $this->samaran($this->b), $this->samaran($this->c)];

        // Bulan: A 350 (1), B 250 (2), Saya 100 (3); C (September) tidak ada
        $this->get(route('leaderboard.index', ['periode' => 'bulan']))->assertOk()
            ->assertSeeInOrder([$a, '350', $b, '250', 'Saya', '100'])
            ->assertDontSee($c);

        // Semua: A 350 (1), B 250 (2), C 250 (2), Saya 100 (4)
        $this->get(route('leaderboard.index', ['periode' => 'semua']))->assertOk()
            ->assertViewHas('hasil', fn ($hasil) => $hasil->baris->pluck('peringkat')->all() === [1, 2, 2, 4])
            ->assertSeeInOrder([$a, $b, $c, 'Saya']);

        // Minggu (12–15 Okt): B 250 (1), Saya 100 (2); A (10 Okt) tidak ada
        $this->get(route('leaderboard.index', ['periode' => 'minggu']))->assertOk()
            ->assertViewHas('hasil', fn ($hasil) => $hasil->baris->pluck('peringkat')->all() === [1, 2])
            ->assertSeeInOrder([$b, 'Saya'])
            ->assertDontSee($a);
    }

    public function test_periode_tidak_valid_dianggap_bulan(): void
    {
        $this->siapkanContoh();
        $this->actingAs($this->d);

        $this->get(route('leaderboard.index', ['periode' => 'tahun']))->assertOk()
            ->assertViewHas('hasil', fn ($hasil) => $hasil->periode === 'bulan')
            ->assertDontSee($this->samaran($this->c));

        // Array (?periode[]=semua) tidak boleh error
        $this->get('/leaderboard?periode[]=semua')->assertOk()
            ->assertViewHas('hasil', fn ($hasil) => $hasil->periode === 'bulan');
    }

    // ---------- Data user lain ----------

    public function test_nama_asli_dan_email_tidak_tampil(): void
    {
        $this->siapkanContoh();

        $respons = $this->actingAs($this->d)->get(route('leaderboard.index', ['periode' => 'semua']))->assertOk();

        foreach ([$this->a, $this->b, $this->c] as $lain) {
            $respons->assertDontSee($lain->name)->assertDontSee($lain->email);
            $respons->assertSee($this->samaran($lain));
        }
        // Data user lain tidak pernah ditandai sebagai "Saya"
        $respons->assertViewHas('hasil', fn ($hasil) => $hasil->baris->where('adalahSaya', true)->pluck('poin')->all() === [100]);
    }

    public function test_tidak_bisa_mengakses_data_user_lain(): void
    {
        $this->siapkanContoh();

        // Penonton berbeda → baris "Saya" berbeda; query string tidak bisa memilih user lain.
        $this->actingAs($this->b)->get(route('leaderboard.index', ['periode' => 'semua', 'user_id' => $this->d->id]))
            ->assertOk()
            ->assertViewHas('hasil', fn ($hasil) => $hasil->posisiSaya['poin'] === 250 && $hasil->posisiSaya['peringkat'] === 2)
            ->assertSee($this->samaran($this->d))
            ->assertDontSee($this->d->name)
            ->assertDontSee($this->d->email);
    }

    public function test_admin_tidak_masuk_peringkat(): void
    {
        $this->siapkanContoh();
        $admin = User::factory()->admin()->create(['name' => 'Admin Rahasia', 'email' => 'admin-rahasia@contoh.test']);
        $this->berhasil($admin, 1000, '2026-10-14 09:00:00');

        $this->actingAs($this->d)->get(route('leaderboard.index'))->assertOk()
            ->assertDontSee($this->samaran($admin))
            ->assertDontSee('1.000 poin')
            ->assertViewHas('hasil', fn ($hasil) => $hasil->totalPeserta === 3);

        // Admin boleh membuka, tidak masuk peringkat, tidak tampil sebagai "Saya" (Keputusan no. 4)
        $this->actingAs($admin)->get(route('leaderboard.index'))->assertOk()
            ->assertDontSee('data-saya', false)
            ->assertSee('Kamu belum punya poin di periode ini.')
            ->assertViewHas('hasil', fn ($hasil) => $hasil->posisiSaya === null && $hasil->baris->count() === 3);
    }

    // ---------- Alternatif ----------

    public function test_empty_state(): void
    {
        $user = User::factory()->create();

        // A1: belum ada yang punya poin
        $this->actingAs($user)->get(route('leaderboard.index'))->assertOk()
            ->assertSee('Belum ada poin. Ikuti tantangan pertama!')
            ->assertSee(route('tantangan.index'))
            ->assertDontSee('data-podium', false);
    }

    public function test_saya_belum_punya_poin_di_periode_ini(): void
    {
        $this->siapkanContoh();
        $baru = User::factory()->create();

        // A2: ada peringkat, tetapi saya tidak ada di dalamnya
        $this->actingAs($baru)->get(route('leaderboard.index'))->assertOk()
            ->assertSee('Kamu belum punya poin di periode ini.')
            ->assertDontSee('data-saya', false)
            ->assertSee('data-podium', false);
    }

    public function test_posisi_saya_di_luar_sepuluh_besar_tampil_di_bawah_tabel(): void
    {
        foreach (range(1, 11) as $i) {
            $this->berhasil(User::factory()->create(), 100 + $i * 10, '2026-10-05 09:00:00');
        }
        $saya = User::factory()->create();
        $this->berhasil($saya, 50, '2026-10-05 09:00:00');

        $this->actingAs($saya)->get(route('leaderboard.index'))->assertOk()
            ->assertViewHas('hasil', fn ($hasil) => $hasil->baris->count() === 10)
            ->assertSeeInOrder(['…', 'Saya', '50'])
            ->assertSee('data-saya', false)
            ->assertDontSee('Kamu belum punya poin di periode ini.');
    }

    public function test_membuka_leaderboard_menilai_tantangan_semua_user(): void
    {
        $lain = User::factory()->create();
        $tantangan = Tantangan::factory()->create(['durasi_hari' => 3]);
        $peserta = PesertaTantangan::factory()->for($tantangan)->for($lain)->create(['mulai' => '2026-10-01']);

        $this->actingAs(User::factory()->create())->get(route('leaderboard.index'))->assertOk();

        // Selesai 3 Okt < 15 Okt → dinilai saat Leaderboard dibuka (tanpa data pemakaian → gagal).
        $this->assertSame(PesertaTantangan::STATUS_GAGAL, $peserta->refresh()->status);
    }

    // ---------- Kartu Total Poin di halaman Tantangan (Keputusan no. 1) ----------

    public function test_kartu_total_poin_menampilkan_peringkat_periode_semua(): void
    {
        $this->siapkanContoh();

        // Periode semua: D peringkat 4 dari 4 (C dari September ikut dihitung)
        $this->actingAs($this->d)->get(route('tantangan.index'))->assertOk()
            ->assertSee('Peringkat 4 dari 4')
            ->assertSee(route('leaderboard.index'));

        $this->actingAs(User::factory()->create())->get(route('tantangan.index'))->assertOk()
            ->assertSee('Belum masuk peringkat');
    }

    private function siapkanContoh(): void
    {
        $this->a = User::factory()->create(['name' => 'Nadia Rahma', 'email' => 'nadia@contoh.test']);
        $this->b = User::factory()->create(['name' => 'Rara Saputri', 'email' => 'rara@contoh.test']);
        $this->c = User::factory()->create(['name' => 'Sinta Lestari', 'email' => 'sinta@contoh.test']);
        $this->d = User::factory()->create(['name' => 'Dewi Anggraini', 'email' => 'dewi@contoh.test']);

        $this->berhasil($this->a, 250, '2026-10-10 09:00:00');
        $this->berhasil($this->a, 100, '2026-10-01 09:00:00');
        $this->berhasil($this->b, 250, '2026-10-12 09:00:00');
        $this->berhasil($this->c, 250, '2026-09-14 09:00:00');
        $this->berhasil($this->d, 100, '2026-10-13 09:00:00');
    }

    private function berhasil(User $user, int $poin, string $dinilaiPada): PesertaTantangan
    {
        return PesertaTantangan::factory()->berhasil()->for($user)->create([
            'tantangan_id' => Tantangan::factory()->create(['poin' => $poin])->id,
            'mulai' => Carbon::parse($dinilaiPada)->subDays(10)->toDateString(),
            'dinilai_pada' => $dinilaiPada,
        ]);
    }

    private function samaran(User $user): string
    {
        return $this->service->namaSamaran($user);
    }
}
