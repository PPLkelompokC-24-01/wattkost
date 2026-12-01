<?php

// Pemilik: Dhias – Pengumuman (PBI 29). Route admin wajib middleware 'role:admin'.

use App\Http\Controllers\Admin\PengumumanController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('pengumuman', PengumumanController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['pengumuman' => 'pengumuman']);
});
