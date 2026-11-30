<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * PBI 31 Data contoh notifikasi untuk Selenium: tepat 2 notifikasi BELUM dibaca milik penghuni1.
 * Notifikasi lama penghuni1 dihapus dulu supaya angka lonceng selalu 2 (bisa dijalankan ulang).
 *
 * Belum dipanggil DatabaseSeeder (menunggu izin Puti). Jalankan manual:
 *   php artisan db:seed --class=NotifikasiSeeder
 */
class NotifikasiSeeder extends Seeder
{
    public function run(): void
    {
        $penghuni = UserSeeder::userDemo();
        $penghuni->notifications()->delete();

        // Isi sama dengan yang nanti dikirim PBI 22 (lonjakan) dan PBI 09 (pengingat token).
        $contoh = [
            [
                'type' => 'App\\Notifications\\LonjakanPemakaianNotification',
                'data' => [
                    'jenis' => 'lonjakan',
                    'judul' => 'Pemakaian listrik melonjak',
                    'pesan' => 'Pemakaian 14 Okt 2026 sebesar 3,20 kWh, 1,6× rata-rata biasanya. Alat dengan kenaikan terbesar: Kipas.',
                    'url' => Route::has('lonjakan.index') ? route('lonjakan.index', absolute: false) : null,
                ],
                'created_at' => now()->subHour(),
            ],
            [
                'type' => 'App\\Notifications\\PengingatTokenNotification',
                'data' => [
                    'jenis' => 'pengingat_token',
                    'judul' => 'Token hampir habis',
                    'pesan' => 'Sisa token diperkirakan habis dalam 2 hari. Segera isi ulang token listrik.',
                    'url' => route('analisis.prediksi', absolute: false),
                ],
                'created_at' => now(),
            ],
        ];

        foreach ($contoh as $notifikasi) {
            $penghuni->notifications()->create([
                'id' => (string) Str::uuid(),
                'read_at' => null,
                ...$notifikasi,
            ]);
        }
    }
}
