<?php

namespace App\Observers;

use App\Models\PemakaianHarian;
use App\Services\DeteksiLonjakanService;
use App\Services\PengingatTokenService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Didaftarkan lewat #[ObservedBy] di model PemakaianHarian (PR M2).
 * Catatan pemakaian memicu pengecekan pengingat token (PBI 09) dan deteksi lonjakan tanggal catatan itu (PBI 22).
 * ShouldHandleEventsAfterCommit: PemakaianHarianController::store() menyimpan banyak baris dalam satu transaksi,
 * jadi pengecekan baru jalan setelah semua baris tersimpan. Pemanggilan per baris tetap menghasilkan
 * 1 pengingat (1 per siklus token) dan 1 peringatan lonjakan (1 per tanggal). Lihat docs/ARSITEKTUR.md.
 * Catatan: hapus pemakaian di PBI 02 memakai query builder, jadi tidak memicu observer ini.
 */
class PemakaianHarianObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private PengingatTokenService $pengingat,
        private DeteksiLonjakanService $lonjakan,
    ) {}

    public function saved(PemakaianHarian $pemakaian): void
    {
        $this->pengingat->periksa($pemakaian->user);
        $this->lonjakan->periksa($pemakaian->user, $pemakaian->tanggal);
    }
}
