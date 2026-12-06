<?php

// Pemilik: Puti (P4) – Akun Saya (PBI 32), penghuni & admin.

use App\Http\Controllers\AkunController;
use Illuminate\Support\Facades\Route;

// Tanpa {id}: semua aksi memakai akun yang sedang login
Route::middleware('auth')->controller(AkunController::class)->prefix('akun')->name('akun.')->group(function () {
    Route::get('/', 'edit')->name('edit');
    Route::put('/', 'update')->name('update');
    Route::put('/sandi', 'sandi')->name('sandi');
    Route::delete('/', 'destroy')->name('destroy');
});
