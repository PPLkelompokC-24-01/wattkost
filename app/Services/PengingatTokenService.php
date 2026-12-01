<?php

namespace App\Services;

use App\Data\HasilPrediksi;
use App\Models\PengaturanPengguna;
use App\Models\User;
use App\Notifications\PengingatTokenNotification;
use Carbon\CarbonInterface;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Pengingat token hampir habis (PBI 09), tanpa cron: dipanggil observer SisaKwh/PemakaianHarian
 * dan saat Beranda dibuka. Urutan logika di docs/pbi/PBI-09-pengingat-token.md.
 */
final class PengingatTokenService
{
    public function __construct(private PrediksiTokenService $prediksi) {}

    /** true kalau pengingat dikirim pada panggilan ini. */
    public function periksa(User $user, bool $dariBeranda = false): bool
    {
        // User tanpa baris pengaturan → nilai bawaan dari model; baris baru disimpan hanya saat perlu menulis
        $pengaturan = $user->pengaturanPengguna()->firstOrNew();

        if (! $pengaturan->pengingat_aktif) {
            return false;
        }

        // Dari Beranda maksimal 1× per hari per user
        if ($dariBeranda) {
            if ($pengaturan->pengingat_dicek_pada?->isToday()) {
                return false;
            }

            $pengaturan->pengingat_dicek_pada = today();
            $pengaturan->save();
        }

        $status = $this->status($user, $pengaturan);

        if ($status === null) {
            return false;
        }

        // Satu pengingat per siklus token: siklus baru dimulai setelah ada pembelian token
        if ($pengaturan->pengingat_terakhir_pada !== null && ! $this->adaPembelianSetelah($user, $pengaturan->pengingat_terakhir_pada)) {
            return false;
        }

        $user->notify(new PengingatTokenNotification($status['judul'], $status['pesan'], $pengaturan->pengingat_email));

        $pengaturan->pengingat_terakhir_pada = now();
        $pengaturan->save();

        return true;
    }

    /**
     * Isi kartu peringatan di Beranda; null kalau tidak berlaku (pengingat nonaktif, belum ada sisa kWh, atau token aman).
     * Tidak memakai aturan 1 pengingat per siklus: kartu tetap tampil sampai token aman lagi.
     *
     * @return array{judul: string, pesan: string, habis: bool}|null
     */
    public function kartuBeranda(User $user): ?array
    {
        $pengaturan = $user->pengaturanPengguna()->firstOrNew();

        return $pengaturan->pengingat_aktif ? $this->status($user, $pengaturan) : null;
    }

    /**
     * 10 pengingat token terakhir milik user, terbaru dulu. Filter jenis di PHP (bukan query JSON) supaya jalan di SQLite.
     *
     * @return Collection<int, DatabaseNotification>
     */
    public function riwayat(User $user): Collection
    {
        return $user->notifications()->latest()->get()
            ->filter(fn (DatabaseNotification $notifikasi) => ($notifikasi->data['jenis'] ?? null) === 'pengingat_token')
            ->take(10)
            ->values();
    }

    /**
     * Langkah 3–4 spesifikasi: prediksi ada dan sisa hari ≤ batas → judul & pesan pengingat.
     *
     * @return array{judul: string, pesan: string, habis: bool}|null
     */
    private function status(User $user, PengaturanPengguna $pengaturan): ?array
    {
        $hasil = $this->prediksi->prediksi($user);

        if ($hasil === null) {
            return null;
        }

        $sisaHari = (int) floor($hasil->sisaHari);

        if ($sisaHari > $pengaturan->pengingat_batas_hari) {
            return null;
        }

        return $this->isi($hasil, $sisaHari);
    }

    private function adaPembelianSetelah(User $user, CarbonInterface $waktu): bool
    {
        return $user->pembelianToken()->where('created_at', '>', $waktu)->exists();
    }

    /** @return array{judul: string, pesan: string, habis: bool} */
    private function isi(HasilPrediksi $hasil, int $sisaHari): array
    {
        if ($hasil->sisaKwh <= 0) {
            return ['judul' => 'Token sudah habis', 'pesan' => 'Sisa kWh terakhir 0 kWh. Segera beli token.', 'habis' => true];
        }

        $tanggal = $hasil->perkiraanHabis->translatedFormat('l, d M Y');
        // Sisa > 0 tapi kurang dari 1 hari (keputusan tim, 28 Nov). Bukan "hari ini": pembacaan malam hari bisa habis besok.
        $kapan = $sisaHari === 0 ? 'kurang dari 1 hari lagi' : "dalam {$sisaHari} hari";

        return [
            'judul' => 'Token hampir habis',
            'pesan' => "Token diperkirakan habis {$kapan} ({$tanggal}). Segera beli token.",
            'habis' => false,
        ];
    }
}
