<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// API Controllers
use App\Http\Controllers\Api\DestinationApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\BookingApiController;
use App\Http\Controllers\Api\BookingLookupApiController;
use App\Http\Controllers\Api\PaymentApiController;
use App\Http\Controllers\Api\TenantTicketApiController;
use App\Http\Controllers\Api\TenantReportApiController;

/*
|--------------------------------------------------------------------------
| API User
|--------------------------------------------------------------------------
*/

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


/*
|--------------------------------------------------------------------------
| API Destinasi Wisata
|--------------------------------------------------------------------------
*/

Route::get('/destinations', [
    DestinationApiController::class,
    'index',
]);

Route::get('/destinations/{id}', [
    DestinationApiController::class,
    'show',
]);


/*
|--------------------------------------------------------------------------
| API Authentication
|--------------------------------------------------------------------------
*/

Route::post('/auth/login', [
    AuthApiController::class,
    'login',
])->middleware('throttle:5,1');

Route::post('/auth/logout', [
    AuthApiController::class,
    'logout',
])->middleware('auth:sanctum');


/*
|--------------------------------------------------------------------------
| API Booking
|--------------------------------------------------------------------------
*/

// Membuat pemesanan tiket
Route::post('/bookings', [
    BookingApiController::class,
    'store',
])->middleware('throttle:10,1');

// Melihat detail pemesanan berdasarkan kode booking
Route::get('/bookings/{booking_code}', [
    BookingLookupApiController::class,
    'show',
])->middleware('throttle:20,1');


/*
|--------------------------------------------------------------------------
| API Payment
|--------------------------------------------------------------------------
*/

// Melihat status pembayaran berdasarkan referensi pembayaran
Route::get('/payments/{payment_reference}', [
    PaymentApiController::class,
    'show',
])->middleware('throttle:20,1');


/*
|--------------------------------------------------------------------------
| API Tenant - Ticket Validation dan Reporting
|--------------------------------------------------------------------------
*/

Route::prefix('tenants/{tenant}')
    ->middleware([
        'auth:sanctum',
        'tenant',
        'role:tenant_admin',
    ])
    ->group(function () {

        // Mencari tiket
        Route::get('/tickets', [
            TenantTicketApiController::class,
            'search',
        ]);

        // Memvalidasi tiket masuk
        Route::post('/tickets/{ticket}/verify', [
            TenantTicketApiController::class,
            'verify',
        ]);

        // Mengambil laporan tenant
        Route::get('/reports', [
            TenantReportApiController::class,
            'index',
        ]);

    });
