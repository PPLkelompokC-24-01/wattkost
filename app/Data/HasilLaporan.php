<?php

namespace App\Data;

use Illuminate\Support\Collection;

/**
 * Hasil LaporanService::bulanan() (PBI 14). Tidak disimpan ke database; dipakai pratinjau dan PDF supaya angkanya sama.
 * kWh, persentase & kg CO2 tidak dibulatkan (bulatkan di view). persenPerubahan sudah 1 desimal (dari PerbandinganService).
 * totalBiaya null kalau tarif belum diisi (UC-14 A2). persenPerubahan null kalau statusPerubahan 'tanpa_pembanding'.
 * statusPerubahan: 'turun' | 'naik' | 'sama' | 'tanpa_pembanding'.
 */
final readonly class HasilLaporan
{
    /**
     * @param  Collection<int, array{namaAlat: string, kwhPerBulan: float, persentase: float}>  $alatTerboros  maks. 3, urut kWh menurun
     * @param  Collection<int, array{namaAlat: string, kwh: float}>  $perAlat  semua alat ber-kWh > 0 untuk grafik, urut kWh menurun
     */
    public function __construct(
        public string $periode,
        public bool $adaData,
        public float $totalKwh,
        public ?int $totalBiaya,
        public float $kwhBulanLalu,
        public ?float $persenPerubahan,
        public string $statusPerubahan,
        public Collection $alatTerboros,
        public ?float $kgCo2,
        public RekapToken $pembelianToken,
        public Collection $perAlat,
    ) {}
}
