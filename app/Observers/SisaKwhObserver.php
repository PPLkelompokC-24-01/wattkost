<?php

namespace App\Observers;

use App\Models\SisaKwh;
use App\Services\DeteksiLonjakanService;
use App\Services\PengingatTokenService;

/**
 * Didaftarkan lewat #[ObservedBy] di model SisaKwh (PR M2).
 * Pembacaan meteran baru memicu pengecekan pengingat token (PBI 09) dan deteksi lonjakan hari ini (PBI 22).
 * Lihat docs/ARSITEKTUR.md.
 */
class SisaKwhObserver
{
    public function __construct(
        private PengingatTokenService $pengingat,
        private DeteksiLonjakanService $lonjakan,
    ) {}

    public function created(SisaKwh $sisaKwh): void
    {
        $this->pengingat->periksa($sisaKwh->user);
        $this->lonjakan->periksa($sisaKwh->user);
    }
}
