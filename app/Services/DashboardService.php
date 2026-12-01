<?php

namespace App\Services;

use App\Data\HasilDashboard;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * PBI 10 Dashboard pemakaian. Rumus di docs/pbi/PBI-10-dashboard.md.
 * Tidak ada rumus kWh/biaya baru: kWh dari KonsumsiService, estimasi biaya dari EstimasiBiayaService,
 * perubahan dari PerbandinganService, tarif dari TarifService. Di sini hanya penjumlahan per periode.
 */
final class DashboardService
{
    public const TREN = ['harian', 'mingguan', 'bulanan'];

    public const JUMLAH_HARI = 14;

    public const JUMLAH_MINGGU = 8;

    public const JUMLAH_BULAN = 6;

    public function __construct(
        private KonsumsiService $konsumsi,
        private EstimasiBiayaService $estimasiBiaya,
        private PerbandinganService $perbandingan,
        private TarifService $tarif,
    ) {}

    public function ringkasan(User $user, int $tahun, int $bulan, string $tren = 'harian', ?CarbonInterface $hariIni = null): HasilDashboard
    {
        $hariIni = CarbonImmutable::parse(($hariIni ?? now())->toDateString());
        $awal = CarbonImmutable::create($tahun, $bulan, 1);
        // Periode bulan: tanggal 1 s/d akhir bulan, maks. hari ini
        $akhir = $awal->endOfMonth()->startOfDay()->min($hariIni);

        $perTanggal = $akhir->lt($awal) ? collect() : $this->konsumsi->kwhPerTanggal($user, $awal, $akhir);
        $totalKwh = (float) $perTanggal->sum();
        $hariTercatat = $perTanggal->count();
        $banding = $this->perbandingan->bandingkan($user, $tahun, $bulan);
        $tren = in_array($tren, self::TREN, true) ? $tren : 'harian';

        return new HasilDashboard(
            totalKwh: $totalKwh,
            rataKwhPerHari: $hariTercatat > 0 ? $totalKwh / $hariTercatat : 0.0,
            hariTercatat: $hariTercatat,
            estimasiBiaya: $this->estimasiBiaya->estimasiBulanan($user, $tahun, $bulan)?->totalBiaya,
            persenPerubahan: $banding->persen,
            statusPerubahan: $banding->status,
            tren: $tren,
            // ASUMSI (menunggu PO): tren berakhir di akhir bulan terpilih, maks. hari ini (bulan berjalan = hari ini).
            baris: $this->barisTren($user, $tren, $akhir, $this->tarif->tarifPerKwh($user)),
        );
    }

    /**
     * Baris tren urut waktu (terlama dulu). kWh per periode = jumlah kwhPerTanggal; periode tanpa catatan = 0.
     * biaya = round(kWh × tarif), null kalau tarif kosong.
     *
     * @return Collection<int, array{label: string, kwh: float, biaya: ?int}>
     */
    private function barisTren(User $user, string $tren, CarbonImmutable $akhir, ?float $tarif): Collection
    {
        $periode = match ($tren) {
            'mingguan' => $this->periodeMingguan($akhir),
            'bulanan' => $this->periodeBulanan($akhir),
            default => $this->periodeHarian($akhir),
        };

        $perTanggal = $this->konsumsi->kwhPerTanggal($user, $periode->first()['awal'], $akhir);

        return $periode->map(function (array $p) use ($perTanggal, $tarif) {
            $dari = $p['awal']->toDateString();
            $sampai = $p['akhir']->toDateString();
            $kwh = (float) $perTanggal->filter(fn (float $nilai, string $tanggal) => $tanggal >= $dari && $tanggal <= $sampai)->sum();

            return [
                'label' => $p['label'],
                'kwh' => $kwh,
                'biaya' => $tarif === null ? null : (int) round($kwh * $tarif),
            ];
        })->values();
    }

    /** 14 tanggal terakhir s/d $akhir. Label "02 Okt". */
    private function periodeHarian(CarbonImmutable $akhir): Collection
    {
        return collect(range(self::JUMLAH_HARI - 1, 0))->map(function (int $mundur) use ($akhir) {
            $tanggal = $akhir->subDays($mundur);

            return ['awal' => $tanggal, 'akhir' => $tanggal, 'label' => $tanggal->translatedFormat('d M')];
        });
    }

    /**
     * 8 minggu Senin–Minggu, minggu terakhir = minggu yang memuat $akhir (dihitung hanya s/d $akhir).
     * Label tetap Senin–Minggu penuh: "28 Sep – 04 Okt".
     */
    private function periodeMingguan(CarbonImmutable $akhir): Collection
    {
        $seninTerakhir = $akhir->startOfWeek(CarbonInterface::MONDAY);

        return collect(range(self::JUMLAH_MINGGU - 1, 0))->map(function (int $mundur) use ($seninTerakhir, $akhir) {
            $senin = $seninTerakhir->subWeeks($mundur);
            $minggu = $senin->addDays(6);

            return [
                'awal' => $senin,
                'akhir' => $minggu->min($akhir),
                'label' => $senin->translatedFormat('d M').' – '.$minggu->translatedFormat('d M'),
            ];
        });
    }

    /** 6 bulan terakhir s/d bulan $akhir (bulan terakhir dihitung hanya s/d $akhir). Label "Okt 2026". */
    private function periodeBulanan(CarbonImmutable $akhir): Collection
    {
        $bulanTerakhir = $akhir->startOfMonth();

        return collect(range(self::JUMLAH_BULAN - 1, 0))->map(function (int $mundur) use ($bulanTerakhir, $akhir) {
            $awal = $bulanTerakhir->subMonthsNoOverflow($mundur);

            return [
                'awal' => $awal,
                'akhir' => $awal->endOfMonth()->startOfDay()->min($akhir),
                'label' => $awal->translatedFormat('M Y'),
            ];
        });
    }
}
