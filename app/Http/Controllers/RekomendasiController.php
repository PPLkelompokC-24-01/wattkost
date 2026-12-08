<?php

namespace App\Http\Controllers;

use App\Data\Rekomendasi;
use App\Http\Requests\Rekomendasi\TandaiRekomendasiRequest;
use App\Models\TipsHemat;
use App\Services\RekomendasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** PBI 12 — Rekomendasi Hemat: kartu tips untuk alat paling boros bulan ini + tandai sudah dilakukan. */
class RekomendasiController extends Controller
{
    private const TAB = ['semua', 'belum', 'sudah'];

    public function __construct(private RekomendasiService $service) {}

    public function index(Request $request): View
    {
        $tab = $this->tab($request->query('tab'));
        $semua = $this->service->daftar($request->user(), now()->year, now()->month);

        return view('rekomendasi.index', [
            'tab' => $tab,
            // A1: tanpa alat boros, semua rekomendasi berupa tips umum tanpa alat
            'adaAlatBoros' => $semua->contains(fn (Rekomendasi $r) => $r->alatId !== null),
            'daftar' => $semua
                ->filter(fn (Rekomendasi $r) => $tab === 'semua' || $r->sudahDilakukan === ($tab === 'sudah'))
                ->values(),
        ]);
    }

    public function tandai(TandaiRekomendasiRequest $request): RedirectResponse
    {
        $tertanda = $this->service->tandai(
            $request->user(),
            TipsHemat::findOrFail($request->integer('tips_hemat_id')),
            $request->user()->alatListrik()->findOrFail($request->integer('alat_listrik_id')),
        );

        $tab = $this->tab($request->input('tab')); // input hidden di form: tab tempat tombol diklik

        return redirect()->route('rekomendasi.index', $tab === 'semua' ? [] : ['tab' => $tab])
            ->with('sukses', $tertanda ? 'Rekomendasi ditandai sudah dilakukan.' : 'Tanda rekomendasi dibatalkan.');
    }

    /** Nilai selain semua|belum|sudah (termasuk array atau kosong) dianggap "semua". */
    private function tab(mixed $nilai): string
    {
        return in_array($nilai, self::TAB, true) ? $nilai : 'semua';
    }
}
