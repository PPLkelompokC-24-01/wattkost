<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

/**
 * PBI 31 Kelola notifikasi (lonceng & halaman Notifikasi).
 *
 * Semua query lewat $user->notifications(), jadi notifikasi milik user lain tidak pernah ketemu
 * (findOrFail → ModelNotFoundException → 404 di controller).
 */
final class NotifikasiService
{
    public const PER_HALAMAN = 15;

    public function jumlahBelumDibaca(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    /** Dipakai halaman untuk menyembunyikan tombol "Hapus yang sudah dibaca". */
    public function jumlahSudahDibaca(User $user): int
    {
        return $user->readNotifications()->count();
    }

    /** Terbaru dulu, 15 per halaman. */
    public function daftar(User $user): LengthAwarePaginator
    {
        return $user->notifications()->paginate(self::PER_HALAMAN);
    }

    public function tandaiDibaca(User $user, string $id): DatabaseNotification
    {
        $notifikasi = $user->notifications()->findOrFail($id);
        $notifikasi->markAsRead();

        return $notifikasi;
    }

    /** @return int jumlah notifikasi yang diubah */
    public function tandaiSemuaDibaca(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => now()]);
    }

    public function hapus(User $user, string $id): void
    {
        $user->notifications()->findOrFail($id)->delete();
    }

    /** @return int jumlah notifikasi yang dihapus */
    public function hapusYangSudahDibaca(User $user): int
    {
        return $user->readNotifications()->delete();
    }

    /**
     * URL tujuan yang aman untuk redirect setelah dibuka: hanya URL ke host aplikasi ini.
     * Path relatif ("/token") dianggap host sendiri; "//host-lain" ditolak.
     * Kosong / host lain / bukan http(s) → null (controller kembali ke daftar notifikasi).
     */
    public function urlTujuan(DatabaseNotification $notifikasi): ?string
    {
        $url = $notifikasi->data['url'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
            return $url;
        }

        $tujuan = parse_url($url);
        $aplikasi = parse_url(url('/'));

        $hostSama = isset($tujuan['host']) && strcasecmp($tujuan['host'], $aplikasi['host'] ?? '') === 0;
        $skemaAman = in_array(strtolower($tujuan['scheme'] ?? ''), ['http', 'https'], true);

        return $hostSama && $skemaAman ? $url : null;
    }
}
