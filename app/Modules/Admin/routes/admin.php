<?php

use App\Modules\Admin\Http\Controllers\AdminBankAccountController;
use App\Modules\Admin\Http\Controllers\AdminCommissionController;
use App\Modules\Admin\Http\Controllers\AdminGateController;
use App\Modules\Admin\Http\Controllers\AdminPlatformCommissionController;
use App\Modules\Admin\Http\Controllers\AdminRefundController;
use App\Modules\Admin\Http\Controllers\AdminTenantController;
use App\Modules\Admin\Http\Controllers\AdminTenantPasswordController;
use App\Modules\Admin\Http\Controllers\AdminTenantStatusController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::admin(function (): void {

    // 1. Route Dashboard Super Admin (Mengarah ke view modular admin::dashboard)
    Route::get('/dashboard', fn () => view('admin::dashboard'))->name('dashboard');

    // 2. Route Pengawasan Tenant (Read-Only Detail, Update Ditolak)
    Route::get('/tenants', [AdminTenantController::class, 'index'])->name('tenants.index');
    Route::get('/tenants/{tenant}', [AdminTenantController::class, 'show'])->name('tenants.show');
    Route::get('/tenants/{tenant}/edit', [AdminTenantController::class, 'show'])->name('tenants.edit');
    Route::match(['put', 'patch'], '/tenants/{tenant}', [AdminTenantController::class, 'update'])
        ->middleware('can:update,tenant')
        ->name('tenants.update');

    // 3. Route Ubah Status (Aktif/Nonaktif)
    Route::post('/tenants/{tenant}/status', AdminTenantStatusController::class)->name('tenants.status');

    // 4. Route Admin Tenant
    Route::put('/tenants/{tenant}/users/{user}/password', [AdminTenantPasswordController::class, 'update'])
        ->name('tenants.users.password.update');

    // 5. Route Komisi
    Route::post('/tenants/{tenant}/commission', [AdminCommissionController::class, 'store'])->name('tenants.commission.store');

    // 6. Route Rekening Bank
    Route::post('/tenants/{tenant}/bank', [AdminBankAccountController::class, 'store'])->name('tenants.bank.store');
    Route::post('/tenants/{tenant}/bank/{account}/verify', [AdminBankAccountController::class, 'verify'])->name('tenants.bank.verify');
    Route::post('/tenants/{tenant}/bank/{account}/primary', [AdminBankAccountController::class, 'makePrimary'])->name('tenants.bank.primary');

    Route::get('/platform-commissions', [AdminPlatformCommissionController::class, 'index'])
        ->name('platform-commissions.index');
    Route::post('/platform-commissions/qris', [AdminPlatformCommissionController::class, 'storeQris'])
        ->name('platform-commissions.qris.store');
    Route::post('/platform-commissions/{tenant}/settle', [AdminPlatformCommissionController::class, 'settle'])
        ->name('platform-commissions.settle');

    Route::get('/refunds', [AdminRefundController::class, 'index'])->name('refunds.index');
    Route::post('/refunds/{refundRequest}/process', [AdminRefundController::class, 'process'])
        ->name('refunds.process');

    Route::get('/withdrawals', fn () => redirect()->route('admin.platform-commissions.index'))
        ->name('withdrawals.index');
    Route::post('/withdrawals/{withdrawal}/approve', static fn (string $withdrawal) => abort(404))
        ->name('withdrawals.approve');
    Route::post('/withdrawals/{withdrawal}/reject', static fn (string $withdrawal) => abort(404))
        ->name('withdrawals.reject');
    Route::post('/withdrawals/{withdrawal}/disburse', static fn (string $withdrawal) => abort(404))
        ->name('withdrawals.disburse');

    Route::get('/gates', [AdminGateController::class, 'index'])->name('gates.index');
    Route::post('/gates', [AdminGateController::class, 'store'])->name('gates.store');
    Route::post('/gates/{gate}/rotate', [AdminGateController::class, 'rotate'])->name('gates.rotate');
    Route::get('/gates/{gate}/qr', [AdminGateController::class, 'qr'])->name('gates.qr');

});
