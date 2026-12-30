<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\AdjustmentController;
use App\Http\Controllers\Bpa1Controller;
use App\Http\Controllers\OvertimeImportController;
use App\Http\Controllers\ThrController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollInputController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\SlipController;
use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RegulationController;
use App\Http\Controllers\TerRatesController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForcePasswordChange;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware(['auth', EnsureActiveUser::class, ForcePasswordChange::class])->group(function () {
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

    // Ganti kata sandi sendiri (semua peran). Dibatasi 5 percobaan per menit.
    Route::get('/akun/kata-sandi', [AccountPasswordController::class, 'edit'])->name('password.edit');
    Route::put('/akun/kata-sandi', [AccountPasswordController::class, 'update'])
        ->middleware('throttle:5,1')->name('password.update');

    // Manajemen pengguna: hanya Super Admin.
    Route::middleware($rolesFor('pengguna'))->prefix('pengguna')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/tambah', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}/ubah', [UserController::class, 'edit'])->whereNumber('user')->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->whereNumber('user')->name('update');
        Route::post('/{user}/status', [UserController::class, 'status'])->whereNumber('user')->name('status');
        Route::post('/{user}/reset-sandi', [UserController::class, 'resetPassword'])->whereNumber('user')->name('reset-password');
    });

    // Parameter regulasi berversi: hanya Super Admin. Tidak ada edit di tempat, hanya versi baru.
    Route::middleware($rolesFor('parameter-regulasi'))->prefix('parameter-regulasi')->name('regulation.')->group(function () {
        Route::get('/', [RegulationController::class, 'index'])->name('index');
        Route::post('/', [RegulationController::class, 'store'])->name('store');
        Route::delete('/parameter/{parameter}', [RegulationController::class, 'destroy'])->whereNumber('parameter')->name('destroy');

        Route::post('/ter/pratinjau', [TerRatesController::class, 'preview'])->name('ter.preview');
        Route::get('/ter/pratinjau', [TerRatesController::class, 'show'])->name('ter.preview.show');
        Route::post('/ter', [TerRatesController::class, 'store'])->name('ter.store');
        Route::delete('/ter/{date}', [TerRatesController::class, 'destroy'])->where('date', '\d{4}-\d{2}-\d{2}')->name('ter.destroy');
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

    // Saldo awal pajak: total akumulasi bulan-bulan sebelum aplikasi dipakai, hanya HR Admin.
    Route::middleware($rolesFor('saldo-awal'))->prefix('saldo-awal-pajak')->name('opening.')->group(function () {
        Route::get('/', [OpeningBalanceController::class, 'index'])->name('index');
        Route::post('/', [OpeningBalanceController::class, 'save'])->name('save');
        Route::get('/templat', [OpeningBalanceController::class, 'template'])->name('template');
        Route::post('/impor', [OpeningBalanceController::class, 'import'])->name('import');
    });

    // THR keagamaan: usulan menurut Permenaker 6/2016, hanya HR Admin.
    Route::middleware($rolesFor('thr'))->prefix('thr')->name('thr.')->group(function () {
        Route::get('/', [ThrController::class, 'index'])->name('index');
        Route::post('/', [ThrController::class, 'save'])->name('save');
    });

    // Impor lembur per hari dari CSV, hanya HR Admin.
    Route::middleware($rolesFor('impor-lembur'))->prefix('impor-lembur')->name('overtime-import.')->group(function () {
        Route::get('/', [OvertimeImportController::class, 'index'])->name('index');
        Route::get('/templat', [OvertimeImportController::class, 'template'])->name('template');
        Route::post('/', [OvertimeImportController::class, 'import'])->name('import');
    });

    // Koreksi periode terkunci: dibayarkan atau dipotong pada periode Draft berikutnya, hanya HR Admin.
    Route::middleware($rolesFor('koreksi'))->prefix('koreksi')->name('adjustments.')->group(function () {
        Route::get('/', [AdjustmentController::class, 'index'])->name('index');
        Route::post('/', [AdjustmentController::class, 'store'])->name('store');
        Route::delete('/{adjustment}', [AdjustmentController::class, 'destroy'])->whereNumber('adjustment')->name('destroy');
    });

    // Rekap BPA1: lembar kerja bukti pemotongan PPh 21 (bukan bukti resmi), hanya HR Admin.
    Route::middleware($rolesFor('rekap-bpa1'))->prefix('rekap-bpa1')->name('bpa1.')->group(function () {
        Route::get('/', [Bpa1Controller::class, 'index'])->name('index');
        Route::get('/csv', [Bpa1Controller::class, 'csv'])->name('csv');
        Route::get('/{employee}', [Bpa1Controller::class, 'worksheet'])->whereNumber('employee')->name('worksheet');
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
