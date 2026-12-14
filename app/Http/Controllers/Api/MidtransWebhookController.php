<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MidtransNotificationService;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        MidtransNotificationService $notifications,
    ): JsonResponse {
        $payload = $request->all();
        $requiredFields = [
            'order_id' => 100,
            'status_code' => 10,
            'gross_amount' => 30,
            'signature_key' => 128,
            'transaction_id' => 150,
            'transaction_status' => 30,
            'merchant_id' => 100,
            'payment_type' => 30,
            'currency' => 3,
        ];

        foreach ($requiredFields as $requiredField => $maxLength) {
            if (
                ! is_string($payload[$requiredField] ?? null)
                || $payload[$requiredField] === ''
                || strlen($payload[$requiredField]) > $maxLength
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Notifikasi Midtrans tidak lengkap.',
                ], 422);
            }
        }

        if (! is_numeric($payload['gross_amount']) || (float) $payload['gross_amount'] <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Nominal notifikasi Midtrans tidak valid.',
            ], 422);
        }

        if (blank(config('services.midtrans.signature_secret_key'))) {
            return response()->json([
                'success' => false,
                'message' => 'Signature Secret Key Midtrans belum dikonfigurasi.',
            ], 503);
        }

        if (! $notifications->verifySignature($payload)) {
            return response()->json([
                'success' => false,
                'message' => 'Signature notifikasi Midtrans tidak valid.',
            ], 403);
        }

        try {
            $notifications->process($payload);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Pembayaran untuk notifikasi tidak ditemukan.',
            ], 404);
        } catch (DomainException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json(['success' => true]);
    }
}
