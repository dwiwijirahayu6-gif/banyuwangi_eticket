<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use App\Services\BookingService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BookingApiController extends Controller
{
    public function store(
        Request $request,
        BookingService $service
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'destination_id' => [
                'required',
                'integer',
                'exists:destinations,id',
            ],
            'visit_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'customer_name' => [
                'required',
                'string',
                'max:100',
            ],
            'customer_email' => [
                'required',
                'email',
                'max:150',
            ],
            'customer_phone' => [
                'required',
                'regex:/^(\+62|62|0)8\d{8,12}$/',
            ],
            'quantities' => [
                'required',
                'array',
            ],
            'quantities.*' => [
                'nullable',
                'integer',
                'min:0',
                'max:'.BookingService::MAX_TICKETS_PER_BOOKING,
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi pemesanan gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $destination = Destination::findOrFail(
            $data['destination_id']
        );

        try {
            $booking = $service->checkout(
                $destination,
                $data
            );
        } catch (DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $booking->load([
            'items.ticketType',
            'payment',
        ]);

        $payment = $booking->payment;
        $midtransAttempt = $payment->attempts()
            ->where('provider_name', 'midtrans')
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Pemesanan berhasil dibuat.',
            'data' => [
                'booking' => [
                    'booking_code' => $booking->booking_code,
                    'customer_name' => $booking->customer_name,
                    'customer_email' => $booking->customer_email,
                    'customer_phone' => $booking->customer_phone,
                    'visit_date' => $booking->visit_date?->toDateString(),
                    'total_amount' => $booking->total_amount,
                    'status' => $booking->status,
                    'expires_at' => $booking->expires_at?->toIso8601String(),
                    'items' => $booking->items->map(function ($item) {
                        return [
                            'ticket_type_id' => $item->ticket_type_id,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price_snapshot,
                            'subtotal' => $item->subtotal,
                        ];
                    })->values(),
                ],
                'payment' => [
                    'payment_reference' => $payment->payment_reference,
                    'gross_amount' => $payment->gross_amount,
                    'status' => $payment->status,
                    'qris_payload' => $payment->qris_payload,
                    'qris_image_url' => $midtransAttempt?->qr_code_url
                        ? route('api.payments.qris-image', [
                            'payment_reference' => $payment->payment_reference,
                            'booking_code' => $booking->booking_code,
                            'email' => $booking->customer_email,
                        ])
                        : null,
                ],
            ],
        ], 201);
    }
}
