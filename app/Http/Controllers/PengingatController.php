<?php

namespace App\Http\Controllers;

use App\Http\Requests\Pengingat\UpdatePengaturanPengingatRequest;
use App\Services\PengingatTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** PBI 09 — Pengingat Token: pengaturan pengingat (pengaturan_pengguna) + riwayat pengingat terakhir. */
class PengingatController extends Controller
{
    public function index(Request $request, PengingatTokenService $service): View
    {
        $user = $request->user();

        return view('pengingat.index', [
            // Belum punya baris → nilai bawaan dari model; membuka halaman tidak menyimpan apa pun
            'pengaturan' => $user->pengaturanPengguna()->firstOrNew(),
            'riwayat' => $service->riwayat($user),
        ]);
    }

    public function update(UpdatePengaturanPengingatRequest $request): RedirectResponse
    {
        // Lewat relasi user login: pengaturan orang lain tidak tersentuh. Siklus pengingat tidak direset.
        $request->user()->pengaturanPengguna()->updateOrCreate([], $request->dataPengaturan());

        return redirect()->route('pengingat.index')->with('sukses', 'Pengaturan pengingat disimpan.');
    }
}
