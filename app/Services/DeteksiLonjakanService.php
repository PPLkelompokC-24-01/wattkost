<?php

namespace App\Services;

use App\Data\EstimasiAlat;
use App\Models\PeringatanLonjakan;
use App\Models\User;
use App\Notifications\LonjakanPemakaianNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Deteksi lonjakan pemakaian harian (PBI 22), tanpa cron: dipanggil observer PemakaianHarian/SisaKwh.
 * Lonjakan = kWh satu tanggal > ambang × rata-rata 7 hari sebelumnya. Aturan di docs/pbi/PBI-22-deteksi-lonjakan.md.
 */
final class DeteksiLonjakanService
{
    public function __construct(private KonsumsiService $konsumsi) {}

    /** Cek satu tanggal (default hari ini). Mengembalikan peringatan yang tersimpan, atau null kalau tidak melonjak. */
    public function periksa(User $user, ?CarbonInterface $tanggal = null): ?PeringatanLonjakan
    {
        $tanggal = Carbon::instance($tanggal ?? today())->startOfDay();
        // Panjang jendela = minimal hari data (keduanya 7): semua hari di jendela wajib tercatat
        $hari = (int) config('wattkost.lonjakan_min_hari');

        $harian = $this->konsumsi->kwhPerTanggal($user, $tanggal->copy()->subDays($hari), $tanggal->copy()->subDay());
        $rata = $harian->sum() / $hari;

        if ($harian->count() < $hari || $rata <= 0) {
            return $this->hapus($user, $tanggal);
        }

        $kwhTanggal = (float) ($this->konsumsi->kwhPerTanggal($user, $tanggal, $tanggal)->first() ?? 0);
        // Dibandingkan setelah dibulatkan 2 desimal, sama dengan kolom rasio decimal(5,2) yang disimpan & ditampilkan
        $rasio = round($kwhTanggal / $rata, 2);

        // Tidak melonjak (atau data tanggal itu sudah diperbaiki) → peringatan lama dihapus
        if ($rasio <= (float) config('wattkost.lonjakan_ambang')) {
            return $this->hapus($user, $tanggal);
        }

        $data = [
            'kwh_tanggal' => round($kwhTanggal, 2),
            'kwh_rata_rata' => round($rata, 2),
            'rasio' => $rasio,
            'tingkat' => $rasio >= (float) config('wattkost.lonjakan_tinggi')
                ? PeringatanLonjakan::TINGKAT_TINGGI
                : PeringatanLonjakan::TINGKAT_SEDANG,
            'alat_listrik_id' => $this->alatPenyumbang($user, $tanggal, $hari),
        ];

        // Cari dengan whereDate, bukan updateOrCreate(['tanggal' => ...]): SQLite menyimpan 'Y-m-d 00:00:00'
        $peringatan = $user->peringatanLonjakan()->whereDate('tanggal', $tanggal)->first();

        if ($peringatan !== null) {
            $peringatan->update($data); // dicek_pada tidak disentuh

            return $peringatan;
        }

        $peringatan = $user->peringatanLonjakan()->create(['tanggal' => $tanggal] + $data);

        // Notifikasi hanya saat peringatan baru dibuat → sekali per tanggal
        $user->notify(new LonjakanPemakaianNotification(
            $this->pesan($peringatan),
            $user->pengaturanPengguna()->firstOrNew()->pengingat_email, // firstOrNew: baris pengaturan tidak disimpan
        ));

        return $peringatan;
    }

    /** Peringatan terbaru yang belum ditandai sudah dicek (kartu Beranda); null kalau tidak ada. */
    public function kartuBeranda(User $user): ?PeringatanLonjakan
    {
        return $user->peringatanLonjakan()->with('alatListrik')
            ->whereNull('dicek_pada')
            ->latest('tanggal')
            ->first();
    }

    /** true kalau ke-7 hari sebelum hari ini tercatat, sehingga pemakaian hari ini bisa dicek. */
    public function deteksiAktif(User $user): bool
    {
        $hari = (int) config('wattkost.lonjakan_min_hari');

        return $this->konsumsi->kwhPerTanggal($user, today()->subDays($hari), today()->subDay())->count() >= $hari;
    }

    /**
     * Total kWh per tanggal 30 hari terakhir untuk x-chart; tanggal tanpa catatan = null (titik dilewati).
     *
     * @return array{labels: list<string>, data: list<?float>}
     */
    public function grafik30Hari(User $user): array
    {
        $awal = today()->subDays(29);
        $perTanggal = $this->konsumsi->kwhPerTanggal($user, $awal, today());

        // Tanpa catatan sama sekali → array kosong supaya x-chart menampilkan empty state, bukan 30 titik null
        if ($perTanggal->isEmpty()) {
            return ['labels' => [], 'data' => []];
        }

        $tanggal = collect(range(0, 29))->map(fn (int $i) => $awal->copy()->addDays($i));

        return [
            'labels' => $tanggal->map(fn (Carbon $t) => $t->translatedFormat('d M'))->all(),
            'data' => $tanggal->map(fn (Carbon $t) => $perTanggal->get($t->toDateString()))->all(),
        ];
    }

    private function hapus(User $user, Carbon $tanggal): null
    {
        $user->peringatanLonjakan()->whereDate('tanggal', $tanggal)->delete();

        return null;
    }

    /** Alat dengan selisih terbesar antara kWh tanggal itu dan rata-rata kWh alat itu di 7 hari sebelumnya. */
    private function alatPenyumbang(User $user, Carbon $tanggal, int $hari): ?int
    {
        $rataPerAlat = collect(range(1, $hari))
            ->flatMap(fn (int $mundur) => $this->konsumsi->estimasiHarian($user, $tanggal->copy()->subDays($mundur)))
            ->groupBy('alatId')
            ->map(fn ($estimasi) => $estimasi->sum('kwhPerHari') / $hari);

        $terbesar = $this->konsumsi->estimasiHarian($user, $tanggal)
            ->map(fn (EstimasiAlat $alat) => ['alatId' => $alat->alatId, 'selisih' => $alat->kwhPerHari - ($rataPerAlat->get($alat->alatId) ?? 0)])
            ->sortByDesc('selisih')
            ->first();

        return $terbesar !== null && $terbesar['selisih'] > 0 ? $terbesar['alatId'] : null;
    }

    private function pesan(PeringatanLonjakan $peringatan): string
    {
        $pesan = sprintf(
            'Pemakaian %s sebesar %s, %s× rata-rata biasanya.',
            $peringatan->tanggal->translatedFormat('d M Y'),
            kwh((float) $peringatan->kwh_tanggal),
            angka((float) $peringatan->rasio, 1),
        );
        $alat = $peringatan->alatListrik?->nama_alat;

        return $alat === null ? $pesan : "{$pesan} Alat dengan kenaikan terbesar: {$alat}.";
    }
}
