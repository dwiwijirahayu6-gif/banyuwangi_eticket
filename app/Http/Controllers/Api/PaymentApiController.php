<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\MidtransTenantQrisGateway;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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

        $payment = $this->findVerifiedPayment($request, $payment_reference);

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
        ], 200)->header('Cache-Control', 'private, no-store');
    }

    public function qrisImage(
        Request $request,
        string $payment_reference,
        MidtransTenantQrisGateway $gateway,
    ): JsonResponse|Response {
        $request->validate([
            'booking_code' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
        ]);

        $payment = $this->findVerifiedPayment($request, $payment_reference);

        if (! $payment) {
            return response()->json([
                'success' => false,
                'message' => 'Pembayaran tidak ditemukan atau data verifikasi tidak sesuai.',
            ], 404);
        }

        $attempt = $payment->attempts()
            ->where('provider_name', 'midtrans')
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        if (! $attempt?->qr_code_url) {
            return response()->json([
                'success' => false,
                'message' => 'QR pembayaran tidak tersedia.',
            ], 404);
        }

        try {
            $image = $gateway->fetchQrCode($attempt->qr_code_url);
        } catch (DomainException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response($image->body(), 200, [
            'Content-Type' => $image->header('Content-Type'),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function findVerifiedPayment(Request $request, string $paymentReference): ?Payment
    {
        return Payment::query()
            ->with('booking')
            ->where('payment_reference', $paymentReference)
            ->whereHas('booking', function ($query) use ($request): void {
                $query->where(
                    'booking_code',
                    $request->query('booking_code'),
                )->whereRaw(
                    'LOWER(customer_email) = ?',
                    [strtolower(trim($request->query('email')))],
                );
            })
            ->first();
    }
}
