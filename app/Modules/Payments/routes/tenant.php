<?php

use App\Models\Tenant;
use App\Modules\Payments\Http\Controllers\TenantPaymentSettingController;
use App\Modules\Payments\Http\Controllers\TenantPlatformCommissionController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::get('/komisi-platform', [TenantPlatformCommissionController::class, 'index'])
            ->name('platform-commissions.index');

        Route::get('/saldo-penarikan', function (Tenant $tenant) {
            return redirect()->route('tenant.platform-commissions.index', ['tenant' => $tenant->code]);
        })->name('saldo-penarikan');
        Route::post('/saldo-penarikan', static fn () => abort(404))->name('saldo-penarikan.store');

        Route::get('/pengaturan-pembayaran', [TenantPaymentSettingController::class, 'edit'])->name('payment-setting.edit');
        Route::put('/pengaturan-pembayaran', [TenantPaymentSettingController::class, 'update'])->name('payment-setting.update');
    });
});
