<?php

namespace App\Data;

use Illuminate\Support\Collection;

/**
 * Hasil LeaderboardService::peringkat() (PBI 21). Tidak disimpan ke database.
 * Hanya berisi nama samaran / "Saya" — nama asli, email, dan id user tidak pernah ikut ke view.
 */
final readonly class HasilLeaderboard
{
    /**
     * @param  Collection<int, array{peringkat: int, nama: string, poin: int, jumlahBerhasil: int, adalahSaya: bool}>  $baris  maks. 10, urut peringkat
     * @param  array{peringkat: int, nama: string, poin: int, jumlahBerhasil: int, adalahSaya: bool}|null  $posisiSaya  null kalau poin penonton 0 (atau penonton admin)
     * @param  int  $totalPeserta  jumlah penghuni dengan poin > 0 di periode ini ("Peringkat X dari Y")
     */
    public function __construct(
        public string $periode,
        public Collection $baris,
        public ?array $posisiSaya,
        public int $totalPeserta,
    ) {}
}
