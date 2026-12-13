<?php

use App\Modules\Ticketing\Http\Controllers\TenantReservationController;
use App\Modules\Ticketing\Http\Controllers\TenantTicketValidationController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::get('/reservasi', [TenantReservationController::class, 'index'])->name('reservasi');
        Route::get('/reservasi/{booking}', [TenantReservationController::class, 'show'])->name('reservasi.show');
        Route::post('/reservasi/{booking}/refund', [TenantReservationController::class, 'processRefund'])
            ->name('reservasi.refund.process');
    });

    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::post('/reservasi/{booking}/konfirmasi-pembayaran', [TenantReservationController::class, 'confirmPayment'])
            ->name('reservasi.confirm-payment');
    });

    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::get('/validasi-tiket', [TenantTicketValidationController::class, 'index'])->name('validasi-tiket');
        Route::post('/validasi-tiket/verifikasi', [TenantTicketValidationController::class, 'verify'])->name('validasi-tiket.verify');
    });
});
