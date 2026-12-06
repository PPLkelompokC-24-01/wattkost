<?php

namespace App\Http\Controllers;

use App\Http\Requests\Simulasi\HitungSimulasiRequest;
use App\Services\SimulasiService;
use Illuminate\View\View;

/** PBI 16 Simulasi Hemat. Semua angka dari SimulasiService; hasil tidak disimpan. Tanpa ?alat → hanya form. */
class SimulasiController extends Controller
{
    public function __construct(private readonly SimulasiService $simulasiService) {}

    public function index(HitungSimulasiRequest $request): View
    {
        $user = $request->user();
        [$awal] = periodeBulan($request->validated('bulan')); // kosong → bulan berjalan
        // alat sudah divalidasi milik user (rule exists); findOrFail tetap lewat relasi user
        $alat = $request->filled('alat') ? $user->alatListrik()->findOrFail($request->integer('alat')) : null;

        return view('simulasi.index', [
            'daftarAlat' => $user->alatListrik()->orderBy('nama_alat')->get(['id', 'nama_alat', 'daya_watt']),
            'bulan' => $awal,
            'hasil' => $alat ? $this->simulasiService->hitung(
                $user, $alat, (float) $request->validated('kurangi_jam'), $awal->year, $awal->month
            ) : null,
        ]);
    }
}
