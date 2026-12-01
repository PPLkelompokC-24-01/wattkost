<?php

// Pemilik: Luthfan – Notifikasi (PBI 31).

use App\Http\Controllers\NotifikasiController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('notifikasi')->name('notifikasi.')
    ->controller(NotifikasiController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('/baca-semua', 'bacaSemua')->name('baca-semua');
        Route::patch('/{id}/baca', 'baca')->whereUuid('id')->name('baca');
        Route::delete('/', 'bersihkan')->name('bersihkan');
        Route::delete('/{id}', 'destroy')->whereUuid('id')->name('destroy');
    });
