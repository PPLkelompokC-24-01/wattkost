<?php

namespace App\Services;

use App\Data\EstimasiAlat;
use App\Data\HasilSimulasi;
use App\Models\AlatListrik;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Simulasi hemat (PBI 16): berapa kWh & rupiah yang hemat kalau jam pakai satu alat dikurangi.
 * Rumus kWh selalu lewat KonsumsiService (PBI 3), tarif lewat TarifService (PBI 15).
 */
final class SimulasiService
{
    public function __construct(
        private KonsumsiService $konsumsi,
        private TarifService $tarif,
    ) {}

    public function hitung(User $user, AlatListrik $alat, float $kurangiJam, int $tahun, int $bulan): HasilSimulasi
    {
        /** @var EstimasiAlat|null $estimasi */
        $estimasi = $this->konsumsi->estimasiBulanan($user, $tahun, $bulan)->firstWhere('alatId', $alat->id);

        // A2: alat belum punya catatan pemakaian (rata jam 0) di bulan itu → semua angka 0
        if ($estimasi === null || $estimasi->rataJamPerHari <= 0) {
            return new HasilSimulasi($alat->nama_alat, 0.0, 0.0, 0.0, 0.0, 0.0, null, null, null, adaData: false);
        }

        $jamSesudah = max(0.0, $estimasi->rataJamPerHari - $kurangiJam); // tidak pernah negatif
        $hariDalamBulan = Carbon::create($tahun, $bulan, 1)->daysInMonth;
        $kwhSebelum = $estimasi->kwhPerBulan;
        $kwhSesudah = $this->konsumsi->hitungKwh($alat->daya_watt, $alat->jumlah, $jamSesudah) * $hariDalamBulan;

        // Biaya = round(kWh × tarif), sama dengan biaya per alat di EstimasiBiayaService (PBI 18).
        // A3: tarif belum diisi → semua biaya null.
        $tarif = $this->tarif->tarifPerKwh($user);
        $biayaSebelum = $tarif === null ? null : (int) round($kwhSebelum * $tarif);
        $biayaSesudah = $tarif === null ? null : (int) round($kwhSesudah * $tarif);

        return new HasilSimulasi(
            namaAlat: $alat->nama_alat,
            rataJamSekarang: $estimasi->rataJamPerHari,
            jamSesudah: $jamSesudah,
            kwhSebelum: $kwhSebelum,
            kwhSesudah: $kwhSesudah,
            kwhHemat: $kwhSebelum - $kwhSesudah,
            biayaSebelum: $biayaSebelum,
            biayaSesudah: $biayaSesudah,
            biayaHemat: $tarif === null ? null : $biayaSebelum - $biayaSesudah,
            adaData: true,
        );
    }
}
