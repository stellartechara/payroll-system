<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollInputController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\SlipController;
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

    // Peran yang berhak diambil dari satu sumber: config/modules.php
    $rolesFor = fn (string $slug) => EnsureRole::class . ':' . implode(',', config("modules.items.{$slug}.roles"));

    Route::middleware($rolesFor('karyawan'))->group(function () {
        Route::resource('karyawan', EmployeeController::class)
            ->parameters(['karyawan' => 'employee'])
            ->except('show')
            ->names('employees');
    });

    Route::middleware($rolesFor('jabatan'))->group(function () {
        Route::resource('jabatan', PositionController::class)
            ->parameters(['jabatan' => 'position'])
            ->except('show')
            ->names('positions');
    });

    // Payroll: semua aksi diperiksa lagi per peran di PayrollWorkflowService.
    Route::middleware($rolesFor('payroll'))->prefix('payroll')->name('payroll.')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('index');
        Route::post('/', [PayrollController::class, 'store'])->name('store');
        Route::get('/{period}', [PayrollController::class, 'show'])->name('show');
        Route::post('/{period}/hitung', [PayrollController::class, 'calculate'])->name('calculate');
        Route::post('/{period}/verifikasi', [PayrollController::class, 'verify'])->name('verify');
        Route::post('/{period}/tolak', [PayrollController::class, 'reject'])->name('reject');
        Route::post('/{period}/setujui', [PayrollController::class, 'approve'])->name('approve');
        Route::post('/{period}/bayar', [PayrollController::class, 'markPaid'])->name('paid');
    });

    // Input variabel bulanan dan lembur: hanya HR Admin.
    Route::middleware(EnsureRole::class . ':hr_admin')->prefix('payroll/{period}')->name('payroll.')->group(function () {
        Route::get('/variabel', [PayrollInputController::class, 'variables'])->name('variables');
        Route::put('/variabel', [PayrollInputController::class, 'saveVariables'])->name('variables.save');
        Route::get('/lembur', [PayrollInputController::class, 'overtime'])->name('overtime');
        Route::post('/lembur', [PayrollInputController::class, 'addOvertime'])->name('overtime.store');
        Route::delete('/lembur/{entry}', [PayrollInputController::class, 'deleteOvertime'])->name('overtime.destroy');
    });

    // Audit log: hanya baca (GET), hanya Manager dan Super Admin.
    Route::get('/audit-log', [AuditLogController::class, 'index'])
        ->middleware($rolesFor('audit-log'))
        ->name('audit-log.index');

    // Portal karyawan: hanya slip miliknya sendiri, hanya periode berstatus Paid.
    Route::middleware($rolesFor('slip-gaji'))->prefix('slip-gaji')->name('slips.')->group(function () {
        Route::get('/', [SlipController::class, 'index'])->name('index');
        Route::get('/{period}/unduh', [SlipController::class, 'download'])->whereNumber('period')->name('download');
    });

    // Modul yang belum dibangun memakai halaman placeholder.
    foreach (config('modules.items') as $slug => $item) {
        if (isset($item['route'])) {
            continue;
        }

        Route::get("/modules/{$slug}", ModulePlaceholderController::class)
            ->defaults('slug', $slug)
            ->middleware($rolesFor($slug))
            ->name("modules.{$slug}");
    }
});
