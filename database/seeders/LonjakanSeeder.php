<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data uji Selenium PBI 22 (Beden). TIDAK dipanggil dari DatabaseSeeder; jalankan terpisah setelah seeding utama:
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=LonjakanSeeder
 *
 * penghuni1: 7 hari berturut-turut sampai kemarin ±2 kWh/hari (deterministik), hari ini tanpa catatan.
 * Rata-rata 7 hari = 14,385 ÷ 7 = 2,055 kWh → ambang hari ini 1,5 × 2,055 = 3,08 kWh. Form Pemakaian Harian
 * menyimpan semua alat sekaligus (jam kosong = 0), jadi total yang diisi untuk hari ini harus > 3,08 kWh:
 *   Rice cooker 5 jam + AC 1/2 PK 4 jam = 1,75 + 1,60 = 3,35 kWh → rasio 1,63 (sedang)
 *   Rice cooker 5 jam + AC 1/2 PK 7 jam = 1,75 + 2,80 = 4,55 kWh → rasio 2,21 (tinggi)
 */
class LonjakanSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Jam pakai per hari (daya dari KatalogAlatSeeder): total tanpa Laptop 1,665 kWh. */
    private const JAM = [
        'Kipas angin' => 8,   // 45 W × 8 = 0,36
        'Kulkas mini' => 12,  // 75 W × 12 = 0,90
        'Lampu LED' => 7,     // 10 W × 2 × 7 = 0,14
        'Charger HP' => 3,    // 15 W × 2 × 3 = 0,09
        'Rice cooker' => 0.5, // 350 W × 0,5 = 0,175
    ];

    /** Laptop 65 W bergantian 5/6/7 jam → total harian 1,99 / 2,055 / 2,12 kWh. */
    private const JAM_LAPTOP = [5, 6, 7];

    public function run(): void
    {
        $user = UserSeeder::userDemo();
        $alat = $user->alatListrik()->get()->keyBy('nama_alat');
        $awal = today()->subDays(7);

        // Ganti data 7 hari terakhir + hari ini dari PemakaianHarianSeeder (±5,3 kWh/hari)
        $user->pemakaianHarian()->whereDate('tanggal', '>=', $awal)->delete();
        $user->peringatanLonjakan()->whereDate('tanggal', '>=', $awal)->delete();

        for ($mundur = 7; $mundur >= 1; $mundur--) {
            $jamPerAlat = self::JAM + ['Laptop' => self::JAM_LAPTOP[$mundur % count(self::JAM_LAPTOP)]];

            foreach ($jamPerAlat as $nama => $jam) {
                $user->pemakaianHarian()->create([
                    'alat_listrik_id' => ($alat->get($nama) ?? throw new RuntimeException(
                        "Alat \"{$nama}\" milik penghuni1 tidak ada. Jalankan `php artisan migrate:fresh --seed` dulu."
                    ))->id,
                    'tanggal' => today()->subDays($mundur),
                    'jam_pakai' => $jam,
                ]);
            }
        }
    }
}
