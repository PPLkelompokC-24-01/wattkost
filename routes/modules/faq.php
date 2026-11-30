<?php

// Pemilik: Tata – Bantuan & FAQ (PBI 30): bantuan.index (penghuni) + admin.faq.* ('role:admin').

use App\Http\Controllers\Admin\FaqController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('faq', FaqController::class)->only(['index', 'store', 'update', 'destroy']);
});
