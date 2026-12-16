<?php

namespace App\Services;

use App\Models\Faq;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * PBI 30 — aturan pencarian & urutan FAQ. Satu sumber untuk halaman admin (paginate)
 * dan halaman Bantuan penghuni (semua hasil), supaya hasil carinya selalu sama.
 */
final class FaqService
{
    /**
     * Query FAQ urut urutan ASC lalu id ASC; $kataKunci dicari di pertanyaan & jawaban.
     * LIKE di MySQL dan SQLite sama-sama tidak membedakan huruf besar-kecil, jadi tanpa LOWER().
     *
     * @return Builder<Faq>
     */
    public function query(?string $kataKunci): Builder
    {
        $kataKunci = trim((string) $kataKunci);

        return Faq::query()
            ->when($kataKunci !== '', fn (Builder $query) => $query->where(
                fn (Builder $q) => $q->where('pertanyaan', 'like', "%{$kataKunci}%")
                    ->orWhere('jawaban', 'like', "%{$kataKunci}%")
            ))
            ->orderBy('urutan')
            ->orderBy('id');
    }

    /**
     * Kontrak spesifikasi PBI 30: semua FAQ yang cocok. Kata kunci kosong = semua FAQ.
     *
     * @return Collection<int, Faq>
     */
    public function cari(?string $kataKunci): Collection
    {
        return $this->query($kataKunci)->get();
    }
}
