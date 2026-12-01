<?php

namespace App\Observers;

use App\Models\SisaKwh;
use App\Services\PengingatTokenService;

/**
 * Didaftarkan lewat #[ObservedBy] di model SisaKwh (PR M2).
 * Pembacaan meteran baru memicu pengecekan pengingat token (PBI 09). DeteksiLonjakanService (PBI 22) menyusul.
 * Lihat docs/ARSITEKTUR.md.
 */
class SisaKwhObserver
{
    public function __construct(private PengingatTokenService $pengingat) {}

    public function created(SisaKwh $sisaKwh): void
    {
        $this->pengingat->periksa($sisaKwh->user);
    }
}
