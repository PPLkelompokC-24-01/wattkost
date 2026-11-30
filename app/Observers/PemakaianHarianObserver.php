<?php

namespace App\Observers;

use App\Models\PemakaianHarian;
use App\Services\PengingatTokenService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Didaftarkan lewat #[ObservedBy] di model PemakaianHarian (PR M2).
 * Catatan pemakaian memicu pengecekan pengingat token (PBI 09). DeteksiLonjakanService (PBI 22) menyusul.
 * ShouldHandleEventsAfterCommit: PemakaianHarianController::store() menyimpan banyak baris dalam satu transaksi,
 * jadi pengecekan baru jalan setelah semua baris tersimpan. Pemanggilan per baris tetap menghasilkan
 * 1 pengingat karena aturan 1 pengingat per siklus token. Lihat docs/ARSITEKTUR.md.
 */
class PemakaianHarianObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private PengingatTokenService $pengingat) {}

    public function saved(PemakaianHarian $pemakaian): void
    {
        $this->pengingat->periksa($pemakaian->user);
    }
}
