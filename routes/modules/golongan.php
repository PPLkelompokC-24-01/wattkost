<?php

use App\Http\Controllers\Admin\GolonganTarifController;
use Illuminate\Support\Facades\Route;

// Pemilik: Puti (P4) – Golongan Tarif (PBI 26). Route admin wajib middleware 'role:admin'.

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    // admin.golongan.index|store|update|destroy — tambah & ubah lewat modal, ubah via ?ubah={id}
    Route::resource('golongan-tarif', GolonganTarifController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['golongan-tarif' => 'golongan'])
        ->names('golongan');
});
