<?php

namespace App\Services;

use App\Models\Pengumuman;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Pengumuman admin (PBI 29): pengumuman yang sedang tampil dan status tiap pengumuman. Rumus di docs/pbi/PBI-29-pengumuman.md. */
final class PengumumanService
{
    /**
     * Pengumuman yang tampil hari ini: tampil_mulai <= hari ini DAN (tampil_sampai null ATAU >= hari ini).
     * Urut tampil_mulai terbaru (sama → id terbaru), maksimal $batas baris.
     *
     * @return Collection<int, Pengumuman>
     */
    public function aktif(?CarbonInterface $hariIni = null, int $batas = 3): Collection
    {
        $tanggal = ($hariIni ?? today())->toDateString();

        return Pengumuman::query()
            ->whereDate('tampil_mulai', '<=', $tanggal)
            ->where(fn (Builder $query) => $query
                ->whereNull('tampil_sampai')
                ->orWhereDate('tampil_sampai', '>=', $tanggal))
            ->orderByDesc('tampil_mulai')
            ->orderByDesc('id')
            ->limit($batas)
            ->get();
    }

    /** 'terjadwal' kalau belum mulai, 'berakhir' kalau tampil_sampai sudah lewat, selain itu 'aktif'. */
    public function status(Pengumuman $pengumuman, ?CarbonInterface $hariIni = null): string
    {
        $tanggal = ($hariIni ?? today())->toDateString();

        return match (true) {
            $pengumuman->tampil_mulai->toDateString() > $tanggal => 'terjadwal',
            $pengumuman->tampil_sampai !== null && $pengumuman->tampil_sampai->toDateString() < $tanggal => 'berakhir',
            default => 'aktif',
        };
    }
}
