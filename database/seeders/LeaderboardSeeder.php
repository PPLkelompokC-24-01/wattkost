<?php

namespace Database\Seeders;

use App\Models\PesertaTantangan;
use App\Models\Tantangan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * PBI 21 — data demo Leaderboard (Tika). SENGAJA tidak didaftarkan di DatabaseSeeder (Keputusan no. 3).
 *
 * Jalankan (hanya di DB lokalmu):
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=LeaderboardSeeder
 *
 * - Membuat penghuni3–5@wattkost.test (kalau belum ada) dengan HASH sandi penghuni1, jadi sandinya
 *   tidak ditulis di sini. Cast `hashed` di User tidak meng-hash ulang nilai yang sudah berupa hash.
 * - Memberi keikutsertaan berhasil memakai 4 tantangan dari TantanganSeeder.
 * - Aman dijalankan berkali-kali: kunci updateOrCreate = (user, tantangan, status berhasil).
 *
 * Tanggal dinilai_pada relatif ke hari ini, tiga jenis:
 *   HARI_INI   = hari ini 00:01      → masuk tab Minggu, Bulan, Semua
 *   AWAL_BULAN = tanggal 1 jam 00:01 → masuk Bulan & Semua (Minggu juga, kalau Senin minggu ini ≤ tanggal 1)
 *   LAMA       = 60 hari lalu        → hanya Semua (selalu sebelum Senin minggu ini dan sebelum tanggal 1)
 * Jadi isi tab Semua TIDAK bergantung tanggal; tab Minggu/Bulan bisa sama isinya di awal bulan / hari Senin.
 *
 * Hasil tab Semua (selalu): 1 Penghuni Tiga 350 · 2 Saya/penghuni1 250 (2 berhasil) · 2 Penghuni Empat 250 (1 berhasil)
 *                            · 4 Penghuni Dua 150 · 5 Penghuni Lima 50. Admin tidak diberi poin.
 */
class LeaderboardSeeder extends Seeder
{
    private const HARI_INI = 'hari_ini';

    private const AWAL_BULAN = 'awal_bulan';

    private const LAMA = 'lama';

    /** [email, nama] akun dummy tambahan. */
    private const AKUN_DUMMY = [
        ['penghuni3@wattkost.test', 'Penghuni Tiga'],
        ['penghuni4@wattkost.test', 'Penghuni Empat'],
        ['penghuni5@wattkost.test', 'Penghuni Lima'],
    ];

    /** email => [[judul tantangan (TantanganSeeder), kapan dinilai], ...]. Poin = tantangan.poin. */
    private const POIN = [
        'penghuni3@wattkost.test' => [['Hemat 10% Bulan Ini', self::AWAL_BULAN], ['7 Hari Tanpa Boros', self::LAMA]],      // 250 + 100
        UserSeeder::EMAIL_DEMO => [['Hemat 5% Minggu Ini', self::HARI_INI], ['7 Hari Tanpa Boros', self::LAMA]],          // 150 + 100
        'penghuni4@wattkost.test' => [['Hemat 10% Bulan Ini', self::LAMA]],                                                // 250
        'penghuni2@wattkost.test' => [['7 Hari Tanpa Boros', self::HARI_INI], ['5 Hari Super Hemat', self::AWAL_BULAN]], // 100 + 50
        'penghuni5@wattkost.test' => [['5 Hari Super Hemat', self::HARI_INI]],                                            // 50
    ];

    private const PESAN_BELUM_SEED = 'LeaderboardSeeder berhenti: %s belum ada. '
        .'Jalankan dulu `php artisan migrate:fresh --seed` (hanya di DB lokalmu), '
        .'lalu `php artisan db:seed --class=LeaderboardSeeder`.';

    public function run(): void
    {
        $penghuni1 = User::where('email', UserSeeder::EMAIL_DEMO)->first()
            ?? throw new RuntimeException(sprintf(self::PESAN_BELUM_SEED, 'akun '.UserSeeder::EMAIL_DEMO));

        foreach (self::AKUN_DUMMY as [$email, $nama]) {
            User::firstOrNew(['email' => $email])->forceFill([
                'name' => $nama,
                'role' => User::ROLE_PENGHUNI,
                'password' => $penghuni1->password, // hash, bukan sandi asli
                'email_verified_at' => now(),
            ])->save();
        }

        $tantangan = Tantangan::whereIn('judul', collect(self::POIN)->flatten(1)->pluck(0)->unique())->get()->keyBy('judul');

        foreach (self::POIN as $email => $daftar) {
            $user = User::where('email', $email)->first()
                ?? throw new RuntimeException(sprintf(self::PESAN_BELUM_SEED, "akun {$email}"));

            foreach ($daftar as [$judul, $kapan]) {
                $this->beriPoin($user, $tantangan[$judul]
                    ?? throw new RuntimeException(sprintf(self::PESAN_BELUM_SEED, "tantangan \"{$judul}\"")), $kapan);
            }
        }
    }

    private function beriPoin(User $user, Tantangan $tantangan, string $kapan): void
    {
        $dinilaiPada = match ($kapan) {
            self::HARI_INI => today()->setTime(0, 1),
            self::AWAL_BULAN => today()->startOfMonth()->setTime(0, 1),
            self::LAMA => today()->subDays(60)->setTime(0, 1),
        };
        // Tantangan selesai sehari sebelum dinilai (seperti penilaian saat halaman dibuka).
        $selesai = Carbon::parse($dinilaiPada->toDateString())->subDay();

        $user->pesertaTantangan()->updateOrCreate(
            ['tantangan_id' => $tantangan->id, 'status' => PesertaTantangan::STATUS_BERHASIL],
            [
                'mulai' => $selesai->copy()->subDays($tantangan->durasi_hari - 1),
                'selesai' => $selesai,
                'poin_didapat' => $tantangan->poin,
                'catatan' => null,
                'dinilai_pada' => $dinilaiPada,
            ],
        );
    }
}
