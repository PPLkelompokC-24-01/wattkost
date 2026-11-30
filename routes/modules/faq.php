<?php

// Pemilik: Tata – Bantuan & FAQ (PBI 30): bantuan.index (penghuni) + admin.faq.* ('role:admin').

use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\BantuanController;
use Illuminate\Support\Facades\Route;

// Cukup 'auth': admin juga boleh membuka untuk melihat tampilan penghuni.
Route::middleware('auth')->group(function () {
    Route::get('bantuan', [BantuanController::class, 'index'])->name('bantuan.index');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('faq', FaqController::class)->only(['index', 'store', 'update', 'destroy']);
});
