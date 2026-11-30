<?php

namespace App\Data;

/**
 * Hasil simulasi pengurangan jam pakai satu alat (SimulasiService, PBI 16). Tidak disimpan ke database.
 * Biaya null kalau tarif belum diisi (UC-16 A3). adaData false kalau alat belum punya catatan bulan itu (A2).
 */
final readonly class HasilSimulasi
{
    public function __construct(
        public string $namaAlat,
        public float $rataJamSekarang,
        public float $jamSesudah,
        public float $kwhSebelum,
        public float $kwhSesudah,
        public float $kwhHemat,
        public ?int $biayaSebelum,
        public ?int $biayaSesudah,
        public ?int $biayaHemat,
        public bool $adaData,
    ) {}
}
