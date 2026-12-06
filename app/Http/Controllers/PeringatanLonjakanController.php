<?php

namespace App\Http\Controllers;

use App\Models\PeringatanLonjakan;
use App\Services\DeteksiLonjakanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** PBI 22 — Peringatan Lonjakan Pemakaian: grafik 30 hari + daftar peringatan + tandai sudah dicek. */
class PeringatanLonjakanController extends Controller
{
    public function index(Request $request, DeteksiLonjakanService $service): View
    {
        $user = $request->user();

        return view('lonjakan.index', [
            'grafik' => $service->grafik30Hari($user),
            'deteksiAktif' => $service->deteksiAktif($user),
            'daftarPeringatan' => $user->peringatanLonjakan()->with('alatListrik')->latest('tanggal')->paginate(10),
        ]);
    }

    public function cek(PeringatanLonjakan $peringatan): RedirectResponse
    {
        Gate::authorize('update', $peringatan);
        $peringatan->update(['dicek_pada' => now()]);

        return back()->with('sukses', 'Peringatan ditandai sudah dicek.');
    }
}
