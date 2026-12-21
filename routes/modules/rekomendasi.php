<?php

// Pemilik: Tata – Rekomendasi Hemat (PBI 12).

use App\Http\Controllers\RekomendasiController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('rekomendasi-hemat', [RekomendasiController::class, 'index'])->name('rekomendasi.index');
    Route::post('rekomendasi-hemat/tandai', [RekomendasiController::class, 'tandai'])->name('rekomendasi.tandai');
});
