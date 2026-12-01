<?php

// Pemilik: Rafa – Patungan Token (PBI 19, 27).

use App\Http\Controllers\AnggotaPatunganController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // PBI 27 Teman patungan. Tambah & ubah lewat modal di halaman index (pola CRUD modal, KONVENSI.md)
    Route::resource('patungan/anggota', AnggotaPatunganController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['anggota' => 'anggota'])
        ->names('patungan.anggota');
});
