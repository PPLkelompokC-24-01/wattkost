<?php

namespace App\Services;

use App\Data\HasilLeaderboard;
use App\Models\PesertaTantangan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Leaderboard poin tantangan (PBI 21). Aturan di docs/pbi/PBI-21-leaderboard.md.
 * Global (semua penghuni), nama samaran, admin tidak ikut. Poin diambil dari hasil penilaian
 * TantanganService (peserta_tantangan berhasil) — tidak ada rumus kWh di sini, tidak ada yang disimpan.
 */
final class LeaderboardService
{
    public const PERIODE = ['minggu', 'bulan', 'semua'];

    public const PERIODE_DEFAULT = 'bulan';

    public const BATAS_BARIS = 10;

    public const NAMA_SAYA = 'Saya';

    public function __construct(private TantanganService $tantangan) {}

    /** Periode di luar minggu|bulan|semua dianggap bulan. */
    public function peringkat(User $penonton, string $periode = self::PERIODE_DEFAULT, ?CarbonInterface $hariIni = null): HasilLeaderboard
    {
        // Tanpa cron: tantangan yang durasinya sudah lewat dinilai dulu (semua user).
        $this->tantangan->nilaiSemuaYangSelesai($hariIni);

        return $this->susun($penonton, $periode, $hariIni);
    }

    /**
     * Catatan kartu Total Poin di halaman Tantangan (Keputusan no. 1): periode semua, Y = penghuni dengan poin > 0.
     * Sengaja TIDAK memanggil nilaiSemuaYangSelesai(): halaman Tantangan hanya menilai peserta milik sendiri (PBI 20),
     * peserta user lain baru dinilai saat Leaderboard dibuka.
     */
    public function catatanPeringkat(User $penonton, ?CarbonInterface $hariIni = null): string
    {
        $hasil = $this->susun($penonton, 'semua', $hariIni);

        return $hasil->posisiSaya
            ? "Peringkat {$hasil->posisiSaya['peringkat']} dari {$hasil->totalPeserta}"
            : 'Belum masuk peringkat';
    }

    /** Stabil untuk user yang sama (bergantung id + APP_KEY). Bisa kembar untuk dua user — dibiarkan (Keputusan no. 4). */
    public function namaSamaran(User $user): string
    {
        return 'Penghuni #'.strtoupper(substr(hash('sha256', $user->id.config('app.key')), 0, 4));
    }

    /** Menyusun peringkat dari data yang sudah dinilai (tanpa menilai ulang). */
    private function susun(User $penonton, string $periode, ?CarbonInterface $hariIni): HasilLeaderboard
    {
        $periode = in_array($periode, self::PERIODE, true) ? $periode : self::PERIODE_DEFAULT;
        $hariIni = Carbon::parse(($hariIni ?? now())->toDateString());

        $skor = $this->beriPeringkat($this->skorPerUser($periode, $hariIni));
        $saya = $skor->firstWhere('userId', $penonton->id);
        $atas = $skor->take(self::BATAS_BARIS);

        // Nama samaran butuh model User; cukup dimuat untuk 10 besar + penonton.
        $users = User::query()->whereIn('id', $atas->pluck('userId')->push($penonton->id))->get()->keyBy('id');
        $tampil = fn (array $baris) => $this->untukTampilan($baris, $users[$baris['userId']], $penonton);

        return new HasilLeaderboard(
            periode: $periode,
            baris: $atas->map($tampil)->values(),
            posisiSaya: $saya ? $tampil($saya) : null,
            totalPeserta: $skor->count(),
        );
    }

    /**
     * Jumlah poin & tantangan berhasil per user (non-admin) di periode. Agregasi di PHP supaya sama di MySQL & SQLite.
     *
     * @return Collection<int, array{userId: int, poin: int, jumlahBerhasil: int}>
     */
    private function skorPerUser(string $periode, Carbon $hariIni): Collection
    {
        $query = PesertaTantangan::query()
            ->where('status', PesertaTantangan::STATUS_BERHASIL)
            ->whereHas('user', fn ($q) => $q->where('role', '!=', User::ROLE_ADMIN))
            ->select(['user_id', 'poin_didapat']);

        $awal = match ($periode) {
            'minggu' => $hariIni->copy()->startOfWeek(CarbonInterface::MONDAY),
            'bulan' => $hariIni->copy()->startOfMonth(),
            default => null, // semua: tanpa batas
        };
        if ($awal) {
            $query->whereBetween('dinilai_pada', [$awal, $hariIni->copy()->endOfDay()]);
        }

        return $query->get()
            ->groupBy('user_id')
            ->map(fn (Collection $grup, int|string $userId) => [
                'userId' => (int) $userId,
                'poin' => (int) $grup->sum('poin_didapat'),
                'jumlahBerhasil' => $grup->count(),
            ])
            ->filter(fn (array $s) => $s['poin'] > 0)
            ->values();
    }

    /**
     * Urut: poin turun, jumlahBerhasil turun, user_id naik.
     * Peringkat hanya dari poin: poin sama → peringkat sama (1, 2, 2, 4) — Keputusan no. 2.
     *
     * @param  Collection<int, array{userId: int, poin: int, jumlahBerhasil: int}>  $skor
     * @return Collection<int, array{userId: int, poin: int, jumlahBerhasil: int, peringkat: int}>
     */
    private function beriPeringkat(Collection $skor): Collection
    {
        $urut = $skor->sort(fn (array $a, array $b) => [$b['poin'], $b['jumlahBerhasil'], $a['userId']]
            <=> [$a['poin'], $a['jumlahBerhasil'], $b['userId']])->values();

        $peringkat = 0;
        $poinSebelum = null;

        return $urut->map(function (array $s, int $i) use (&$peringkat, &$poinSebelum) {
            if ($s['poin'] !== $poinSebelum) {
                $peringkat = $i + 1;
                $poinSebelum = $s['poin'];
            }

            return $s + ['peringkat' => $peringkat];
        });
    }

    /**
     * userId sengaja dibuang di sini supaya view hanya menerima samaran.
     *
     * @param  array{userId: int, poin: int, jumlahBerhasil: int, peringkat: int}  $baris
     * @return array{peringkat: int, nama: string, poin: int, jumlahBerhasil: int, adalahSaya: bool}
     */
    private function untukTampilan(array $baris, User $user, User $penonton): array
    {
        $adalahSaya = $user->is($penonton);

        return [
            'peringkat' => $baris['peringkat'],
            'nama' => $adalahSaya ? self::NAMA_SAYA : $this->namaSamaran($user),
            'poin' => $baris['poin'],
            'jumlahBerhasil' => $baris['jumlahBerhasil'],
            'adalahSaya' => $adalahSaya,
        ];
    }
}
