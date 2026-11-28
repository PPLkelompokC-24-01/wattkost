<?php

namespace App\Http\Controllers;

use App\Http\Requests\JadwalAlat\StoreJadwalAlatRequest;
use App\Http\Requests\JadwalAlat\UpdateJadwalAlatRequest;
use App\Models\JadwalAlat;
use App\Services\JadwalAlatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** PBI 28 Kelola jadwal pemakaian alat. Tambah & ubah lewat modal di halaman index (lihat KONVENSI.md). */
class JadwalAlatController extends Controller
{
    public function __construct(private readonly JadwalAlatService $jadwalService) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $ringkasan = $this->jadwalService->ringkasanMingguan($user);

        return view('jadwal.index', [
            'daftarAlat' => $user->alatListrik()->orderBy('nama_alat')->get(['id', 'nama_alat']),
            // Jadwal dari alat yang sudah dihapus (soft delete) tidak ditampilkan
            'jadwalPerHari' => $user->jadwalAlat()->whereHas('alatListrik')->with('alatListrik')
                ->orderBy('hari')->orderBy('jam_mulai')->get()->groupBy('hari'),
            'ringkasan' => $ringkasan,
            'totalJam' => (float) $ringkasan->sum('jamPerMinggu'),
            'totalKwh' => (float) $ringkasan->sum('kwhPerMinggu'),
            // ?ubah=ID milik user lain / tidak ada → 404
            'ubah' => $request->filled('ubah') ? $user->jadwalAlat()->findOrFail($request->integer('ubah')) : null,
        ]);
    }

    public function store(StoreJadwalAlatRequest $request): RedirectResponse
    {
        $request->user()->jadwalAlat()->create($request->dataJadwal());

        return redirect()->route('jadwal.index')->with('sukses', 'Jadwal berhasil ditambahkan.');
    }

    public function update(UpdateJadwalAlatRequest $request, JadwalAlat $jadwal): RedirectResponse
    {
        Gate::authorize('update', $jadwal);
        $jadwal->update($request->dataJadwal());

        return redirect()->route('jadwal.index')->with('sukses', 'Jadwal berhasil diperbarui.');
    }

    public function destroy(JadwalAlat $jadwal): RedirectResponse
    {
        Gate::authorize('delete', $jadwal);
        $jadwal->delete();

        return redirect()->route('jadwal.index')->with('sukses', 'Jadwal dihapus.');
    }
}
