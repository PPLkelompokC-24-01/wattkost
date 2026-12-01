<?php

// Pemilik: Eca – Jadwal Alat (PBI 28) & Simulasi Pemakaian (PBI 16).

use App\Http\Controllers\JadwalAlatController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Tambah & ubah lewat modal di halaman index (pola CRUD modal, KONVENSI.md)
    Route::resource('jadwal-alat', JadwalAlatController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['jadwal-alat' => 'jadwal'])
        ->names('jadwal');
});
