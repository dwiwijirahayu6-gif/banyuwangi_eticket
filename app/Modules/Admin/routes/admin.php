<?php

use App\Modules\Admin\Http\Controllers\AdminBankAccountController;
use App\Modules\Admin\Http\Controllers\AdminCommissionController;
use App\Modules\Admin\Http\Controllers\AdminTenantController;
use App\Modules\Admin\Http\Controllers\AdminTenantRoleController;
use App\Modules\Admin\Http\Controllers\AdminTenantStatusController;
use App\Modules\Admin\Http\Controllers\AdminWithdrawalController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::admin(function (): void {

    // 1. Route Dashboard Super Admin (Mengarah ke view modular admin::dashboard)
    Route::get('/dashboard', fn () => view('admin::dashboard'))->name('dashboard');

    // 2. Route Pengawasan Tenant (Read-Only Detail, Update Ditolak)
    Route::get('/tenants', [AdminTenantController::class, 'index'])->name('tenants.index');
    Route::get('/tenants/{tenant}', [AdminTenantController::class, 'show'])->name('tenants.show');
    Route::match(['put', 'patch'], '/tenants/{tenant}', [AdminTenantController::class, 'update'])
        ->middleware('can:update,tenant')
        ->name('tenants.update');

    // 3. Route Ubah Status (Aktif/Nonaktif)
    Route::post('/tenants/{tenant}/status', AdminTenantStatusController::class)->name('tenants.status');

    // 4. Route Role / Operator
    Route::post('/tenants/{tenant}/roles', [AdminTenantRoleController::class, 'store'])->name('tenants.roles.store');
    Route::delete('/tenants/{tenant}/roles/{user}', [AdminTenantRoleController::class, 'destroy'])->name('tenants.roles.destroy');

    // 5. Route Komisi
    Route::post('/tenants/{tenant}/commission', [AdminCommissionController::class, 'store'])->name('tenants.commission.store');

    // 6. Route Rekening Bank
    Route::post('/tenants/{tenant}/bank', [AdminBankAccountController::class, 'store'])->name('tenants.bank.store');
    Route::post('/tenants/{tenant}/bank/{account}/verify', [AdminBankAccountController::class, 'verify'])->name('tenants.bank.verify');
    Route::post('/tenants/{tenant}/bank/{account}/primary', [AdminBankAccountController::class, 'makePrimary'])->name('tenants.bank.primary');

    // Pencairan dana tenant
    Route::get('/withdrawals', [AdminWithdrawalController::class, 'index'])->name('withdrawals.index');
    Route::post('/withdrawals/{withdrawal}/approve', [AdminWithdrawalController::class, 'approve'])->name('withdrawals.approve');
    Route::post('/withdrawals/{withdrawal}/reject', [AdminWithdrawalController::class, 'reject'])->name('withdrawals.reject');
    Route::post('/withdrawals/{withdrawal}/disburse', [AdminWithdrawalController::class, 'disburse'])->name('withdrawals.disburse');

    // 7. Pengelolaan Gerbang & QR dipindahkan sepenuhnya ke dashboard masing-masing Admin Tenant
    Route::match(['get', 'post', 'put', 'patch', 'delete'], '/gates/{any?}', static function (): never {
        abort(403, 'Pengelolaan gerbang tiket dan QR Code telah dipindahkan ke dashboard masing-masing Admin Tenant.');
    })->where('any', '.*');

});
