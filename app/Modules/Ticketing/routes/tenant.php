<?php

use App\Modules\Ticketing\Http\Controllers\TenantGateController;
use App\Modules\Ticketing\Http\Controllers\TenantReservationController;
use App\Modules\Ticketing\Http\Controllers\TenantTicketValidationController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::get('/pengembalian-dana', [TenantReservationController::class, 'refunds'])->name('reservasi.refunds');
        Route::get('/reservasi', [TenantReservationController::class, 'index'])->name('reservasi');
        Route::get('/reservasi/{booking}', [TenantReservationController::class, 'show'])->name('reservasi.show');
        Route::post('/reservasi/{booking}/refund', [TenantReservationController::class, 'processRefund'])
            ->name('reservasi.refund.process');
        Route::post('/reservasi/{booking}/konfirmasi-pembayaran', [TenantReservationController::class, 'confirmPayment'])
            ->name('reservasi.confirm-payment');
    });

    Route::middleware('tenant.role:tenant_admin,field_officer')->group(function (): void {
        Route::get('/validasi-tiket', [TenantTicketValidationController::class, 'index'])->name('validasi-tiket');
        Route::post('/validasi-tiket/scan/frame', [TenantTicketValidationController::class, 'scanFrame'])
            ->middleware('throttle:qr-scan')
            ->name('validasi-tiket.scan.frame');
        Route::post('/validasi-tiket/scan', [TenantTicketValidationController::class, 'scan'])->name('validasi-tiket.scan');
        Route::post('/validasi-tiket/verifikasi', [TenantTicketValidationController::class, 'verify'])->name('validasi-tiket.verify');
    });

    Route::middleware('tenant.role:tenant_admin')->group(function (): void {
        Route::get('/gerbang-tiket', [TenantGateController::class, 'index'])->name('gerbang-tiket');
        Route::post('/gerbang-tiket', [TenantGateController::class, 'store'])->name('gerbang-tiket.store');
        Route::post('/gerbang-tiket/{gate}/toggle', [TenantGateController::class, 'toggle'])->name('gerbang-tiket.toggle');
        Route::post('/gerbang-tiket/{gate}/rotate', [TenantGateController::class, 'rotate'])->name('gerbang-tiket.rotate');
        Route::get('/gerbang-tiket/{gate}/qr', [TenantGateController::class, 'qr'])->name('gerbang-tiket.qr');
    });
});
