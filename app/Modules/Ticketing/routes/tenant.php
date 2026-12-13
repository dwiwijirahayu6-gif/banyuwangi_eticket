<?php

use App\Modules\Ticketing\Http\Controllers\TenantGateController;
use App\Modules\Ticketing\Http\Controllers\TenantReservationController;
use App\Modules\Ticketing\Http\Controllers\TenantTicketValidationController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::tenant(function (): void {
    // Manajemen Reservasi (FR-TEN-05, UC-16)
    Route::get('/reservasi', [TenantReservationController::class, 'index'])->name('reservasi');
    Route::get('/reservasi/{booking}', [TenantReservationController::class, 'show'])->name('reservasi.show');

    // Validasi Tiket Digital / Check-in Manual (FR-TEN-03, FR-TEN-06)
    Route::get('/validasi-tiket', [TenantTicketValidationController::class, 'index'])->name('validasi-tiket');
    Route::post('/validasi-tiket/verifikasi', [TenantTicketValidationController::class, 'verify'])->name('validasi-tiket.verify');

    // Gerbang Tiket & Cetak QR Tenant
    Route::get('/gerbang-tiket', [TenantGateController::class, 'index'])->name('gerbang-tiket');
    Route::post('/gerbang-tiket', [TenantGateController::class, 'store'])->name('gerbang-tiket.store');
    Route::post('/gerbang-tiket/{gate}/toggle', [TenantGateController::class, 'toggle'])->name('gerbang-tiket.toggle');
    Route::post('/gerbang-tiket/{gate}/rotate', [TenantGateController::class, 'rotate'])->name('gerbang-tiket.rotate');
    Route::get('/gerbang-tiket/{gate}/qr', [TenantGateController::class, 'qr'])->name('gerbang-tiket.qr');
});
