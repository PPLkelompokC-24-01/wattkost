<?php

namespace App\Http\Controllers;

use App\Services\LeaderboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI 21 — Leaderboard poin tantangan (global, nama samaran). Semua aturan di LeaderboardService.
 * Tanpa FormRequest: periode yang tidak dikenal tidak ditolak, tetapi dianggap "bulan" (oleh service).
 */
class LeaderboardController extends Controller
{
    public function __construct(private LeaderboardService $leaderboard) {}

    public function index(Request $request): View
    {
        $periode = $request->query('periode');
        $periode = is_string($periode) ? $periode : LeaderboardService::PERIODE_DEFAULT; // ?periode[]=x → default

        return view('leaderboard.index', [
            'hasil' => $this->leaderboard->peringkat($request->user(), $periode),
        ]);
    }
}
