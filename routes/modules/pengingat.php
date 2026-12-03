<?php

// Pemilik: Beden – Pengingat Token (PBI 09) & Peringatan Lonjakan (PBI 22).

use App\Http\Controllers\PengingatController;
use App\Http\Controllers\PeringatanLonjakanController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('pengingat-token', [PengingatController::class, 'index'])->name('pengingat.index');
    Route::put('pengingat-token', [PengingatController::class, 'update'])->name('pengingat.update');

    Route::get('peringatan-lonjakan', [PeringatanLonjakanController::class, 'index'])->name('lonjakan.index');
    Route::patch('peringatan-lonjakan/{peringatan}/cek', [PeringatanLonjakanController::class, 'cek'])->name('lonjakan.cek');
});
