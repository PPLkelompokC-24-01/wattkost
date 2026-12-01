<?php

namespace Tests\Feature;

use App\Models\PesertaTantangan;
use App\Models\User;
use App\Services\LeaderboardService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LeaderboardSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

/** PBI 21 — LeaderboardSeeder (data Selenium). Tidak didaftarkan di DatabaseSeeder (Keputusan no. 3). */
class LeaderboardSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_berhenti_dengan_pesan_jelas_kalau_penghuni1_belum_ada(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('php artisan migrate:fresh --seed');

        $this->seed(LeaderboardSeeder::class);
    }

    public function test_aman_dijalankan_dua_kali_dan_sandi_dari_hash_penghuni1(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(LeaderboardSeeder::class);
        $jumlahUser = User::count();
        $jumlahPeserta = PesertaTantangan::count();

        $this->seed(LeaderboardSeeder::class);

        $this->assertSame(6, $jumlahUser); // admin, penghuni1–5
        $this->assertSame($jumlahUser, User::count());
        $this->assertSame(8, $jumlahPeserta);
        $this->assertSame($jumlahPeserta, PesertaTantangan::count());

        $hashPenghuni1 = UserSeeder::userDemo()->password;
        foreach (['penghuni3', 'penghuni4', 'penghuni5'] as $nama) {
            $dummy = User::where('email', "{$nama}@wattkost.test")->firstOrFail();
            $this->assertSame($hashPenghuni1, $dummy->password);
            $this->assertFalse($dummy->isAdmin());
        }
    }

    /** Tab Semua sama di hari biasa, awal bulan, hari Senin, dan saat minggu ini melewati batas bulan. */
    public function test_tab_semua_tidak_bergantung_tanggal(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Kamis biasa · Minggu 1 Nov · Senin 2 Nov · Selasa 1 Des (Senin-nya 30 Nov, bulan lalu)
        foreach (['2026-10-15 10:00:00', '2026-11-01 08:00:00', '2026-11-02 08:00:00', '2026-12-01 08:00:00'] as $sekarang) {
            Carbon::setTestNow($sekarang);
            $this->seed(LeaderboardSeeder::class);

            $hasil = app(LeaderboardService::class)->peringkat(UserSeeder::userDemo(), 'semua');

            $this->assertSame([1, 2, 2, 4, 5], $hasil->baris->pluck('peringkat')->all(), $sekarang);
            $this->assertSame([350, 250, 250, 150, 50], $hasil->baris->pluck('poin')->all(), $sekarang);
            $this->assertSame(['peringkat' => 2, 'nama' => 'Saya', 'poin' => 250, 'jumlahBerhasil' => 2, 'adalahSaya' => true], $hasil->posisiSaya, $sekarang);
        }
    }

    public function test_tab_minggu_dan_bulan_sesuai_tanggal(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Kamis 15 Okt: Bulan = penghuni3 250, penghuni2 150 (2×), Saya 150, penghuni5 50; Minggu tanpa penghuni3.
        Carbon::setTestNow('2026-10-15 10:00:00');
        $this->seed(LeaderboardSeeder::class);
        $service = app(LeaderboardService::class);
        $saya = UserSeeder::userDemo();

        $this->assertSame([250, 150, 150, 50], $service->peringkat($saya, 'bulan')->baris->pluck('poin')->all());
        $this->assertSame([150, 100, 50], $service->peringkat($saya, 'minggu')->baris->pluck('poin')->all());

        // Selasa 1 Des: Senin 30 Nov ≤ tanggal 1, jadi data awal bulan juga masuk Minggu → Minggu = Bulan.
        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->seed(LeaderboardSeeder::class);
        $this->assertSame([250, 150, 150, 50], $service->peringkat($saya, 'minggu')->baris->pluck('poin')->all());
        $this->assertSame([250, 150, 150, 50], $service->peringkat($saya, 'bulan')->baris->pluck('poin')->all());
    }
}
