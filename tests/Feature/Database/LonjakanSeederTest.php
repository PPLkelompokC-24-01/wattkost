<?php

namespace Tests\Feature\Database;

use App\Models\PeringatanLonjakan;
use App\Services\DeteksiLonjakanService;
use App\Services\KonsumsiService;
use Database\Seeders\LonjakanSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** PBI 22 — LonjakanSeeder (data Selenium): deterministik, ±2 kWh/hari 7 hari sampai kemarin, hari ini kosong. */
class LonjakanSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-08 10:00:00');
        Notification::fake();
        $this->seed(); // DatabaseSeeder: akun, katalog, alat & pemakaian 30 hari penghuni1
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_tujuh_hari_sekitar_2_kwh_dan_hari_ini_kosong(): void
    {
        // alat_listrik_id null: factory bawaan membuat alat baru yang namanya bisa sama dengan alat demo
        PeringatanLonjakan::factory()->for(UserSeeder::userDemo())->createQuietly(['tanggal' => '2026-10-05', 'alat_listrik_id' => null]);

        $this->seed(LonjakanSeeder::class);

        $user = UserSeeder::userDemo();
        $perTanggal = app(KonsumsiService::class)->kwhPerTanggal($user, today()->subDays(7), today());

        $this->assertSame(['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07'], $perTanggal->keys()->all());
        // 1,665 kWh + Laptop 65 W × 6/5/7 jam bergantian (1–7 Okt)
        foreach ([2.055, 1.99, 2.12, 2.055, 1.99, 2.12, 2.055] as $urutan => $harapan) {
            $this->assertEqualsWithDelta($harapan, $perTanggal->values()[$urutan], 0.001);
        }
        $this->assertTrue(app(DeteksiLonjakanService::class)->deteksiAktif($user));
        // Peringatan lama di rentang itu dihapus; WithoutModelEvents → tidak ada deteksi/notifikasi saat seeding
        $this->assertSame(0, $user->peringatanLonjakan()->count());
        Notification::assertNothingSent();
    }

    public function test_hasil_sama_setiap_kali_dijalankan(): void
    {
        $this->seed(LonjakanSeeder::class);
        $pertama = app(KonsumsiService::class)->kwhPerTanggal(UserSeeder::userDemo(), today()->subDays(7), today())->all();

        $this->seed(LonjakanSeeder::class);
        $kedua = app(KonsumsiService::class)->kwhPerTanggal(UserSeeder::userDemo(), today()->subDays(7), today())->all();

        $this->assertSame($pertama, $kedua);
    }
}
