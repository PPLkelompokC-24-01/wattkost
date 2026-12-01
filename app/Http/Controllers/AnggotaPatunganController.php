<?php

namespace App\Http\Controllers;

use App\Http\Requests\Patungan\StoreAnggotaPatunganRequest;
use App\Http\Requests\Patungan\UpdateAnggotaPatunganRequest;
use App\Models\AnggotaPatungan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** PBI 27 Kelola teman patungan (nama + kamar). Tambah & ubah lewat modal di halaman index (lihat KONVENSI.md). */
class AnggotaPatunganController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('patungan.anggota.index', [
            // Jumlah patungan yang pernah diikuti = banyaknya bagian patungan milik anggota itu
            'daftarAnggota' => $user->anggotaPatungan()->withCount('patunganBagian')->orderBy('nama')->get(),
            // ?ubah=ID milik user lain / sudah dihapus / tidak ada → 404
            'ubah' => $request->filled('ubah') ? $user->anggotaPatungan()->findOrFail($request->integer('ubah')) : null,
        ]);
    }

    public function store(StoreAnggotaPatunganRequest $request): RedirectResponse
    {
        $request->user()->anggotaPatungan()->create($request->validated());

        return redirect()->route('patungan.anggota.index')->with('sukses', 'Teman patungan berhasil ditambahkan.');
    }

    public function update(UpdateAnggotaPatunganRequest $request, AnggotaPatungan $anggota): RedirectResponse
    {
        Gate::authorize('update', $anggota);
        $anggota->update($request->validated());

        return redirect()->route('patungan.anggota.index')->with('sukses', 'Teman patungan berhasil diperbarui.');
    }

    public function destroy(AnggotaPatungan $anggota): RedirectResponse
    {
        Gate::authorize('delete', $anggota);
        $anggota->delete(); // soft delete: nama tetap terbaca di riwayat patungan

        return redirect()->route('patungan.anggota.index')->with('sukses', 'Teman patungan dihapus.');
    }
}
