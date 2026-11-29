<?php

namespace App\Services;

use App\Data\HasilPrediksi;
use App\Models\User;
use App\Notifications\PengingatTokenNotification;
use Carbon\CarbonInterface;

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

        $hasil = $this->prediksi->prediksi($user);

        if ($hasil === null) {
            return false;
        }

        $sisaHari = (int) floor($hasil->sisaHari);

        if ($sisaHari > $pengaturan->pengingat_batas_hari) {
            return false;
        }

        // Satu pengingat per siklus token: siklus baru dimulai setelah ada pembelian token
        if ($pengaturan->pengingat_terakhir_pada !== null && ! $this->adaPembelianSetelah($user, $pengaturan->pengingat_terakhir_pada)) {
            return false;
        }

        [$judul, $pesan] = $this->isi($hasil, $sisaHari);
        $user->notify(new PengingatTokenNotification($judul, $pesan, $pengaturan->pengingat_email));

        $pengaturan->pengingat_terakhir_pada = now();
        $pengaturan->save();

        return true;
    }

    private function adaPembelianSetelah(User $user, CarbonInterface $waktu): bool
    {
        return $user->pembelianToken()->where('created_at', '>', $waktu)->exists();
    }

    /** @return array{0: string, 1: string} [judul, pesan] */
    private function isi(HasilPrediksi $hasil, int $sisaHari): array
    {
        if ($hasil->sisaKwh <= 0) {
            return ['Token sudah habis', 'Sisa kWh terakhir 0 kWh. Segera beli token.'];
        }

        $tanggal = $hasil->perkiraanHabis->translatedFormat('l, d M Y');
        // Sisa > 0 tapi kurang dari 1 hari (keputusan tim, 28 Nov). Bukan "hari ini": pembacaan malam hari bisa habis besok.
        $kapan = $sisaHari === 0 ? 'kurang dari 1 hari lagi' : "dalam {$sisaHari} hari";

        return ['Token hampir habis', "Token diperkirakan habis {$kapan} ({$tanggal}). Segera beli token."];
    }
}
