<?php

namespace App\Services;

use App\Data\HasilLaporan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Laporan bulanan PDF (PBI 14). Tidak punya rumus sendiri: semua angka diambil dari service Sprint 1
 * (PBI 17, 18, 4, 24, 6) supaya laporan selalu sama dengan halaman-halaman itu. Rincian di docs/pbi/PBI-14-laporan-bulanan.md.
 */
final class LaporanService
{
    public function __construct(
        private PerbandinganService $perbandingan,
        private EstimasiBiayaService $biaya,
        private PeringkatAlatService $peringkat,
        private JejakKarbonService $karbon,
        private TokenService $token,
    ) {}

    public function bulanan(User $user, int $tahun, int $bulan): HasilLaporan
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfMonth();
        $banding = $this->perbandingan->bandingkan($user, $tahun, $bulan);
        // Semua alat ber-kWh > 0, urut kWh menurun. Persentase dihitung dari total semua alat (sama dengan halaman PBI 4).
        $peringkat = $this->peringkat->peringkat($user, $tahun, $bulan);

        return new HasilLaporan(
            periode: $awal->translatedFormat('F Y'),
            adaData: $banding->kwhIni > 0, // UC-14 A1: tanpa pemakaian → tidak bisa diunduh
            totalKwh: $banding->kwhIni,
            totalBiaya: $this->biaya->estimasiBulanan($user, $tahun, $bulan)?->totalBiaya, // null = tarif belum diisi (A2)
            kwhBulanLalu: $banding->kwhLalu,
            persenPerubahan: $banding->persen,
            statusPerubahan: $banding->status,
            alatTerboros: $peringkat->take(3)
                ->map(fn (array $baris) => [
                    'namaAlat' => $baris['estimasi']->namaAlat,
                    'kwhPerBulan' => $baris['estimasi']->kwhPerBulan,
                    'persentase' => $baris['persentase'],
                ])
                ->values(),
            kgCo2: $this->karbon->estimasiBulanan($user, $tahun, $bulan)->totalKgCo2,
            pembelianToken: $this->token->rekap($user, $awal, $awal->copy()->endOfMonth()),
            perAlat: $peringkat
                ->map(fn (array $baris) => ['namaAlat' => $baris['estimasi']->namaAlat, 'kwh' => $baris['estimasi']->kwhPerBulan])
                ->values(),
        );
    }
}
