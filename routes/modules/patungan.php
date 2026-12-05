<?php

// Pemilik: Rafa – Patungan Token (PBI 19, 27).

use App\Http\Controllers\AnggotaPatunganController;
use App\Http\Controllers\PatunganController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // PBI 27 Teman patungan. Tambah & ubah lewat modal di halaman index (pola CRUD modal, KONVENSI.md)
    Route::resource('patungan/anggota', AnggotaPatunganController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['anggota' => 'anggota'])
        ->names('patungan.anggota');

    // PBI 19 Patungan token. Didaftarkan SETELAH route anggota supaya /patungan/anggota tidak tertangkap {patungan}.
    Route::controller(PatunganController::class)->prefix('patungan')->name('patungan.')->group(function () {
        Route::get('/', 'index')->name('index'); // ?pembelian={id}
        Route::post('/', 'store')->name('store');
        Route::put('/{patungan}', 'update')->whereNumber('patungan')->name('update');
        Route::delete('/{patungan}', 'destroy')->whereNumber('patungan')->name('destroy');
        Route::patch('/bagian/{bagian}/lunas', 'lunas')->whereNumber('bagian')->name('lunas');
    });
});
