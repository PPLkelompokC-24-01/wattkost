<?php

namespace App\Services;

use App\Models\JadwalAlat;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * PBI 28 Jadwal pemakaian alat: durasi, ringkasan kWh per minggu, dan cek tabrakan jadwal.
 *
 * Jam disimpan & dibandingkan sebagai string "HH:MM:SS" (lihat catatan jadwal_alat di docs/DATABASE.md).
 * Jadwal milik alat yang sudah di-soft delete diabaikan di semua method (keputusan tim, PR PBI 28):
 * datanya tetap ada, tetapi tidak ditampilkan, tidak dihitung, dan tidak ikut dicek tabrakan.
 */
final class JadwalAlatService
{
    /** 1 = Senin … 7 = Minggu (sama dengan Carbon dayOfWeekIso). */
    public const NAMA_HARI = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    public function __construct(private readonly KonsumsiService $konsumsi) {}

    /** Durasi jam dari satu jadwal, mis. 20:00–23:30 → 3.5 */
    public function durasiJam(JadwalAlat $jadwal): float
    {
        $mulai = $this->keWaktu($jadwal->jam_mulai);
        $selesai = $this->keWaktu($jadwal->jam_selesai);

        return $mulai->diffInMinutes($selesai) / 60;
    }

    /**
     * Ringkasan per alat yang punya jadwal, urut nama alat.
     * kwhPerMinggu = KonsumsiService::hitungKwh(daya, jumlah, jamPerMinggu).
     * Total: $ringkasan->sum('jamPerMinggu') dan $ringkasan->sum('kwhPerMinggu').
     *
     * @return Collection<int, array{alatId:int, namaAlat:string, jamPerMinggu:float, kwhPerMinggu:float}>
     */
    public function ringkasanMingguan(User $user): Collection
    {
        return $this->jadwalAktif($user)
            ->with('alatListrik')
            ->get()
            ->groupBy('alat_listrik_id')
            ->map(function (Collection $daftarJadwal) {
                $alat = $daftarJadwal->first()->alatListrik;
                $jamPerMinggu = (float) $daftarJadwal->sum(fn (JadwalAlat $jadwal) => $this->durasiJam($jadwal));

                return [
                    'alatId' => $alat->id,
                    'namaAlat' => $alat->nama_alat,
                    'jamPerMinggu' => $jamPerMinggu,
                    'kwhPerMinggu' => $this->konsumsi->hitungKwh($alat->daya_watt, $alat->jumlah, $jamPerMinggu),
                ];
            })
            ->sortBy('namaAlat')
            ->values();
    }

    /** true kalau rentang jam bertabrakan dengan jadwal lain untuk alat & hari yang sama (abaikan $kecualiId) */
    public function bertabrakan(User $user, int $alatId, int $hari, string $mulai, string $selesai, ?int $kecualiId = null): bool
    {
        return $this->jadwalBertabrakan($user, $alatId, $hari, $mulai, $selesai, $kecualiId) !== null;
    }

    /**
     * Jadwal pertama yang ditabrak (untuk pesan error), atau null.
     * Tabrakan: mulaiBaru < selesaiLama DAN selesaiBaru > mulaiLama → jadwal bersambung (21:00 lalu 21:00) boleh.
     * $mulai / $selesai boleh "H:i" atau "H:i:s".
     */
    public function jadwalBertabrakan(User $user, int $alatId, int $hari, string $mulai, string $selesai, ?int $kecualiId = null): ?JadwalAlat
    {
        return $this->jadwalAktif($user)
            ->with('alatListrik')
            ->where('alat_listrik_id', $alatId)
            ->where('hari', $hari)
            ->when($kecualiId, fn ($query) => $query->whereKeyNot($kecualiId))
            ->where('jam_mulai', '<', $this->formatJam($selesai))
            ->where('jam_selesai', '>', $this->formatJam($mulai))
            ->orderBy('jam_mulai')
            ->first();
    }

    /** Label jam untuk tampilan: 2 → "2 jam", 3.5 → "3,5 jam", 2.25 → "2,25 jam" (maks. 2 desimal, nol di belakang dibuang). */
    public function labelJam(float $jam): string
    {
        return rtrim(rtrim(angka($jam, 2), '0'), ',').' jam';
    }

    /** "20:00" atau "20:00:00" → "20:00:00" (format penyimpanan). */
    public function formatJam(string $jam): string
    {
        return strlen($jam) === 5 ? $jam.':00' : $jam;
    }

    /** Jadwal user yang alatnya belum di-soft delete (whereHas otomatis memakai scope SoftDeletes). */
    /** @return HasMany<JadwalAlat, User> */
    private function jadwalAktif(User $user): HasMany
    {
        return $user->jadwalAlat()->whereHas('alatListrik');
    }

    private function keWaktu(string $jam): Carbon
    {
        return Carbon::createFromFormat('H:i:s', $this->formatJam($jam));
    }
}
