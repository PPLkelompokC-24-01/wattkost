<?php

// Pemilik: Luthfan – Dashboard (PBI 10).
// Dhias menambah route laporan.* (PBI 14) di file ini.

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LaporanController;
use Illuminate\Support\Facades\Route;

// --- Dashboard (PBI 10, Luthfan) ---
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

// --- Laporan (PBI 14, Dhias): tambahkan blok route laporan.* di bawah ini ---
Route::middleware('auth')->group(function () {
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/unduh', [LaporanController::class, 'unduh'])->name('laporan.unduh');
});
