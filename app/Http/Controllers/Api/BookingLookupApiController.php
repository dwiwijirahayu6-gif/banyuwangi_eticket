<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingLookupApiController extends Controller
{
    public function show(
        Request $request,
        string $booking_code,
        BookingService $service
    ): JsonResponse {
        $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        $booking = Booking::query()
            ->where('booking_code', $booking_code)
            ->first();

        if (
            ! $booking ||
            ! hash_equals(
                strtolower($booking->customer_email),
                strtolower(trim($request->query('email')))
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Pemesanan tidak ditemukan atau data verifikasi tidak sesuai.',
            ], 404);
        }

        // Perbarui status jika batas waktu pembayaran telah lewat.
        $service->expireIfNeeded($booking);
        $booking->refresh();

        $booking->load([
            'items.ticketType',
            'payment',
            'tickets',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Detail pemesanan berhasil diambil.',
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
                ],
                'items' => $booking->items->map(function ($item) {
                    return [
                        'ticket_type_id' => $item->ticket_type_id,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price_snapshot,
                        'subtotal' => $item->subtotal,
                    ];
                })->values(),
                'payment' => $booking->payment ? [
                    'payment_reference' => $booking->payment->payment_reference,
                    'gross_amount' => $booking->payment->gross_amount,
                    'status' => $booking->payment->status,
                ] : null,
                'tickets' => $booking->tickets->map(function ($ticket) {
                    return [
                        'ticket_code' => $ticket->ticket_code,
                        'status' => $ticket->status,
                        'visit_date' => $ticket->visit_date,
                    ];
                })->values(),
            ],
        ], 200);
    }
}