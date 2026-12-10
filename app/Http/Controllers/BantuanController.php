<?php

namespace App\Http\Controllers;

use App\Services\FaqService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI 30 — halaman Bantuan (baca & cari FAQ). Terbuka untuk semua yang login, termasuk admin.
 * A1: kata kunci tidak menemukan apa pun → pesan + semua FAQ. A2: belum ada FAQ → empty state (di view).
 */
class BantuanController extends Controller
{
    public function __construct(private readonly FaqService $faqService) {}

    public function index(Request $request): View|RedirectResponse
    {
        $q = $request->query('q');

        // ?q[]=x → buang q. Tidak cukup diabaikan: <x-search> mencetak request('q') dan akan error 500.
        if ($q !== null && ! is_string($q)) {
            return redirect()->route('bantuan.index');
        }

        $daftarFaq = $this->faqService->cari($q);
        $tidakDitemukan = trim((string) $q) !== '' && $daftarFaq->isEmpty();

        return view('bantuan.index', [
            'daftarFaq' => $tidakDitemukan ? $this->faqService->cari(null) : $daftarFaq,
            'tidakDitemukan' => $tidakDitemukan,
        ]);
    }
}
