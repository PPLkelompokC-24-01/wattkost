<?php

namespace App\Http\Controllers;

use App\Services\LaporanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** PBI 14 — Laporan Bulanan PDF. Angka dari LaporanService; pratinjau & PDF memakai hasil yang sama. */
class LaporanController extends Controller
{
    public function __construct(private LaporanService $service) {}

    public function index(Request $request): View
    {
        [$awal] = periodeBulan($request->string('bulan')->toString()); // kosong/tidak valid/masa depan → bulan berjalan

        return view('laporan.index', [
            'bulan' => $awal,
            'hasil' => $this->service->bulanan($request->user(), $awal->year, $awal->month),
        ]);
    }

    /** PDF dibuat langsung (sinkron, tanpa queue) dan tidak disimpan. */
    public function unduh(Request $request): Response
    {
        $user = $request->user();
        [$awal] = periodeBulan($request->string('bulan')->toString());
        $hasil = $this->service->bulanan($user, $awal->year, $awal->month);

        if (! $hasil->adaData) { // UC-14 A1: akses langsung URL unduh untuk bulan tanpa data
            return redirect()->route('laporan.index', ['bulan' => $awal->format('Y-m')])
                ->with('gagal', 'Belum ada data pemakaian di bulan ini, jadi laporan belum bisa diunduh.');
        }

        return Pdf::loadView('laporan.pdf', [
            'hasil' => $hasil,
            'namaPenghuni' => $user->name,
            'namaKost' => $user->profilKost?->nama_kost,
            'dibuatPada' => now(),
        ])->download("laporan-wattkost-{$awal->format('Y-m')}.pdf");
    }
}
