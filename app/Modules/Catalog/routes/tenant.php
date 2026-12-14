<?php

use App\Http\Controllers\TenantProfileController;
use App\Models\Tenant;
use App\Modules\Catalog\Http\Controllers\TenantDestinationController;
use App\Modules\Catalog\Http\Controllers\TenantOnboardingController;
use App\Modules\Catalog\Http\Controllers\TenantTicketController;
use App\Modules\Catalog\Http\Controllers\TenantVisitSlotController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Route portal tenant milik modul Catalog.
 * {ticketType} ter-scope di bawah {tenant} (scopeBindings dari PortalRoutes)
 * dan otomatis difilter oleh global scope TenantContext.
 */
PortalRoutes::tenant(function (): void {
    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::get('/onboarding', [TenantOnboardingController::class, 'edit'])->name('onboarding');
        Route::post('/onboarding', [TenantOnboardingController::class, 'store'])->name('onboarding.store');

        Route::get('/destinasi', [TenantDestinationController::class, 'edit'])->name('destinasi');
        Route::put('/destinasi', [TenantDestinationController::class, 'update'])->name('destinasi.update');
        Route::post('/destinasi/status-operasional', [TenantDestinationController::class, 'updateOperationalStatus'])
            ->name('destinasi.operational-status');
        Route::delete('/destinasi/gallery/{index}', [TenantDestinationController::class, 'deleteGalleryImage'])->name('destinasi.gallery.delete');

        Route::get('/ticket-types', [TenantTicketController::class, 'index'])->name('ticket-types.index');
        Route::post('/ticket-types', [TenantTicketController::class, 'store'])->name('ticket-types.store');
        Route::get('/ticket-types/{ticketType}', [TenantTicketController::class, 'show'])->name('ticket-types.show');
        Route::match(['put', 'patch'], '/ticket-types/{ticketType}', [TenantTicketController::class, 'update'])
            ->name('ticket-types.update');
        Route::delete('/ticket-types/{ticketType}', [TenantTicketController::class, 'destroy'])->name('ticket-types.destroy');
        Route::get('/ticket-manager', fn (Tenant $tenant) => view('catalog::tenant.ticket-manager', ['tenant' => $tenant]))
            ->name('ticket-manager');
        Route::get('/menu-manager', fn (Tenant $tenant) => view('catalog::tenant.ticket-manager', ['tenant' => $tenant]))
            ->name('menu-manager');

        Route::get('/jadwal-kuota', [TenantVisitSlotController::class, 'index'])->name('jadwal-kuota');
        Route::post('/jadwal-kuota', [TenantVisitSlotController::class, 'store'])->name('jadwal-kuota.store');
        Route::put('/jadwal-kuota/{visitSlot}', [TenantVisitSlotController::class, 'update'])->name('jadwal-kuota.update');
        Route::post('/jadwal-kuota/{visitSlot}/toggle', [TenantVisitSlotController::class, 'toggle'])->name('jadwal-kuota.toggle');

        Route::get('/profil', [TenantProfileController::class, 'index'])->name('profil');
        Route::put('/profil', [TenantProfileController::class, 'update'])->name('profil.update');
    });
});
