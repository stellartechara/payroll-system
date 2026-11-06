<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Satu route per modul; akses dibatasi peran di server (bukan hanya disembunyikan di menu).
    foreach (config('modules.items') as $slug => $item) {
        Route::get("/modules/{$slug}", ModulePlaceholderController::class)
            ->defaults('slug', $slug)
            ->middleware(EnsureRole::class . ':' . implode(',', $item['roles']))
            ->name("modules.{$slug}");
    }
});
