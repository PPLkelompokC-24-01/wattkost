<?php

namespace App\Data;

use Illuminate\Support\Collection;

/**
 * Hasil DashboardService::ringkasan() (PBI 10). Tidak disimpan ke database.
 * estimasiBiaya null = tarif belum diisi (UC-10 A2). persenPerubahan null = tanpa pembanding.
 * statusPerubahan: 'turun' | 'naik' | 'sama' | 'tanpa_pembanding' (dari PerbandinganService).
 */
final readonly class HasilDashboard
{
    /**
     * @param  Collection<int, array{label: string, kwh: float, biaya: ?int}>  $baris  urut waktu, terlama dulu
     */
    public function __construct(
        public float $totalKwh,
        public float $rataKwhPerHari,
        public int $hariTercatat,
        public ?int $estimasiBiaya,
        public ?float $persenPerubahan,
        public string $statusPerubahan,
        public string $tren,
        public Collection $baris,
    ) {}
}
