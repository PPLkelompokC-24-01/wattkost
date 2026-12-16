<?php

namespace App\Data;

/**
 * Satu kartu rekomendasi hemat (RekomendasiService, PBI 12). Tidak disimpan ke database.
 * alatId, namaAlat, dan potensi hemat null untuk tips umum tanpa alat (UC-12 A1).
 * rupiahHematPerBulan juga null kalau tarif belum diisi (A2).
 * jamDikurangi = pengurangan jam per hari dasar potensi hemat: 1, atau seluruh rata-rata jam kalau < 1 jam.
 */
final readonly class Rekomendasi
{
    public function __construct(
        public int $tipsId,
        public ?int $alatId,
        public ?string $namaAlat,
        public string $judul,
        public string $isi,
        public ?float $kwhHematPerBulan,
        public ?int $rupiahHematPerBulan,
        public bool $sudahDilakukan,
        public ?float $jamDikurangi = null,
    ) {}
}
