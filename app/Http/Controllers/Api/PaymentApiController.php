<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentApiController extends Controller
{
    public function show(
        Request $request,
        string $payment_reference
    ): JsonResponse {
        $request->validate([
            'booking_code' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
        ]);

        $payment = Payment::query()
            ->with('booking')
            ->where('payment_reference', $payment_reference)
            ->whereHas('booking', function ($query) use ($request) {
                $query->where(
                    'booking_code',
                    $request->query('booking_code')
                )->whereRaw(
                    'LOWER(customer_email) = ?',
                    [strtolower(trim($request->query('email')))]
                );
            })
            ->first();

        if (! $payment) {
            return response()->json([
                'success' => false,
                'message' => 'Pembayaran tidak ditemukan atau data verifikasi tidak sesuai.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status pembayaran berhasil diambil.',
            'data' => [
                'payment_reference' => $payment->payment_reference,
                'gross_amount' => $payment->gross_amount,
                'payment_status' => $payment->status,
                'booking_code' => $payment->booking->booking_code,
                'booking_status' => $payment->booking->status,
                'expires_at' => $payment->booking->expires_at?->toIso8601String(),
            ],
        ], 200);
    }
}