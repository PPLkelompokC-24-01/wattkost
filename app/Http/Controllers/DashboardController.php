<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI 10 Dashboard pemakaian: 4 kartu angka, tren Harian/Mingguan/Bulanan, dan rincian.
 * ?bulan=YYYY-MM lewat periodeBulan() (tidak valid → bulan berjalan); ?tren= di luar daftar → harian (di service).
 */
class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboardService) {}

    public function index(Request $request): View
    {
        $bulan = $request->query('bulan');
        $tren = $request->query('tren');
        [$awal] = periodeBulan(is_string($bulan) ? $bulan : null);

        return view('dashboard.index', [
            'hasil' => $this->dashboardService->ringkasan($request->user(), $awal->year, $awal->month, is_string($tren) ? $tren : 'harian'),
            'periode' => $awal,
        ]);
    }
}
