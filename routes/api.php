<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\BookingApiController;
// API Controllers
use App\Http\Controllers\Api\BookingLookupApiController;
use App\Http\Controllers\Api\DestinationApiController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\PaymentApiController;
use App\Http\Controllers\Api\TenantReportApiController;
use App\Http\Controllers\Api\TenantTicketApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// API User
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// API Destinasi Wisata
Route::get('/destinations', [DestinationApiController::class, 'index']);
Route::get('/destinations/{id}', [DestinationApiController::class, 'show']);
Route::get('/destinations/{id}/ticket-types', [DestinationApiController::class, 'ticketTypes']);

// API Authentication
Route::post('/auth/login', [AuthApiController::class, 'login'])->middleware('throttle:5,1');
Route::post('/auth/logout', [AuthApiController::class, 'logout'])->middleware('auth:sanctum');

// API Booking
Route::post('/bookings', [BookingApiController::class, 'store'])->middleware('throttle:10,1');
Route::get('/bookings/{booking_code}', [BookingLookupApiController::class, 'show'])->middleware('throttle:20,1');

// API Payment
Route::get('/payments/{payment_reference}', [PaymentApiController::class, 'show'])
    ->middleware('throttle:20,1')
    ->name('api.payments.show');
Route::get('/payments/{payment_reference}/qris-image', [PaymentApiController::class, 'qrisImage'])
    ->middleware('throttle:20,1')
    ->name('api.payments.qris-image');
Route::post('/webhooks/midtrans', MidtransWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('api.webhooks.midtrans');

// API Tenant - Ticket Validation dan Reporting
Route::prefix('tenants/{tenant}')
    ->middleware([
        'auth:sanctum',
        'tenant',
        'role:tenant_admin,field_officer',
    ])
    ->group(function () {
        Route::get('/tickets', [TenantTicketApiController::class, 'search']);
        Route::post('/tickets/{ticket}/verify', [TenantTicketApiController::class, 'verify']);
        Route::get('/reports', [TenantReportApiController::class, 'index']);
    });
