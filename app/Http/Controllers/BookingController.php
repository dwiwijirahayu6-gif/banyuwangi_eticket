<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Ticket;
use App\Services\BookingService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class BookingController extends Controller
{
    // Form cek pesanan / pembatalan tiket (kode pesanan + email).
    public function lookupForm()
    {
        return view('bookings.lookup', [
            'cutoffNote' => 'Tiket yang sudah dibayar dapat dibatalkan paling lambat H-1 sebelum tanggal kunjungan.',
        ]);
    }

    public function lookup(Request $request, BookingService $service)
    {
        $data = $request->validate([
            'booking_code' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:150'],
        ], [
            'booking_code.required' => 'Kode pesanan wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $booking = Booking::where('booking_code', strtoupper(trim($data['booking_code'])))
            ->whereRaw('LOWER(customer_email) = ?', [strtolower($data['email'])])
            ->first();

        if (! $booking) {
            return back()->withInput()
                ->with('error', 'Pesanan tidak ditemukan. Periksa kembali kode pesanan dan email Anda.');
        }

        $service->grantAccess($booking);

        return redirect()->route('bookings.show', $booking);
    }

    public function show(Booking $booking, BookingService $service)
    {
        if (! $service->hasAccess($booking)) {
            return redirect()->route('bookings.lookup')
                ->with('error', 'Masukkan kode pesanan dan email untuk mengakses pesanan Anda.');
        }

        $service->expireIfNeeded($booking);
        $booking->load(['items.ticketType.destination', 'tickets', 'payment', 'refundRequest']);

        return view('bookings.show', [
            'booking' => $booking,
            'blockedReason' => $booking->cancellationBlockedReason(),
        ]);
    }

    public function downloadTicketsPdf(Booking $booking, BookingService $service): Response|RedirectResponse
    {
        if (! $service->hasAccess($booking)) {
            return redirect()->route('bookings.lookup')
                ->with('error', 'Masukkan kode pesanan dan email untuk mengakses pesanan Anda.');
        }

        abort_unless(in_array($booking->status, ['paid', 'completed'], true), 404);

        $booking->load([
            'payment',
            'tickets.bookingItem.ticketType.destination',
        ]);
        abort_unless($booking->tickets->isNotEmpty(), 404);

        $writer = new Writer(new ImageRenderer(
            new RendererStyle(300),
            new SvgImageBackEnd,
        ));
        $tickets = $booking->tickets->map(function (Ticket $ticket) use ($writer): array {
            return [
                'ticket' => $ticket,
                'qrCodeDataUri' => 'data:image/svg+xml;base64,'.base64_encode(
                    $writer->writeString($ticket->ticket_code),
                ),
                'statusLabel' => match ($ticket->status) {
                    'issued' => 'Aktif',
                    'checked_in' => 'Sudah digunakan',
                    'expired' => 'Kedaluwarsa',
                    'cancelled' => 'Dibatalkan',
                    default => $ticket->status,
                },
            ];
        });

        return Pdf::loadView('bookings.tickets-pdf', [
            'booking' => $booking,
            'tickets' => $tickets,
        ])->setPaper('a4')->download('E-Tiket-'.$booking->booking_code.'.pdf');
    }

    public function cancel(Request $request, Booking $booking, BookingService $service)
    {
        if (! $service->hasAccess($booking)) {
            return redirect()->route('bookings.lookup')
                ->with('error', 'Masukkan kode pesanan dan email untuk mengakses pesanan Anda.');
        }

        $rules = [
            'cancel_reason' => ['nullable', 'string', 'max:250'],
        ];

        if ($booking->status === 'paid') {
            $rules += [
                'refund_method' => ['required', 'in:bank_transfer,e_wallet'],
                'refund_provider' => ['required', 'string', 'max:80'],
                'refund_account_holder' => ['required', 'string', 'max:255'],
                'refund_account_identifier' => ['required', 'string', 'min:5', 'max:64', 'regex:/\A[0-9+\s-]+\z/'],
            ];
        }

        $validator = Validator::make($request->all(), $rules, [
            'refund_method.required' => 'Pilih metode pengembalian dana.',
            'refund_method.in' => 'Metode pengembalian dana tidak valid.',
            'refund_provider.required' => 'Nama bank atau penyedia e-wallet wajib diisi.',
            'refund_account_holder.required' => 'Nama pemilik rekening atau e-wallet wajib diisi.',
            'refund_account_identifier.required' => 'Nomor rekening atau nomor e-wallet wajib diisi.',
            'refund_account_identifier.regex' => 'Nomor rekening/e-wallet hanya boleh berisi angka, spasi, tanda +, atau tanda -.',
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('bookings.show', $booking)
                ->withErrors($validator)
                ->withInput($request->except([
                    'refund_provider',
                    'refund_account_holder',
                    'refund_account_identifier',
                ]));
        }

        $data = $validator->validated();

        try {
            $wasPaid = $booking->status === 'paid';
            $refundDetails = $wasPaid
                ? [
                    'refund_method' => $data['refund_method'],
                    'refund_provider' => $data['refund_provider'],
                    'refund_account_holder' => $data['refund_account_holder'],
                    'refund_account_identifier' => $data['refund_account_identifier'],
                ]
                : null;
            $service->cancel($booking, $data['cancel_reason'] ?? null, $refundDetails);
        } catch (DomainException $e) {
            return redirect()->route('bookings.show', $booking)->with('error', $e->getMessage());
        }

        $refundRequest = $wasPaid ? $booking->fresh('refundRequest')->refundRequest : null;
        $refundOwner = $refundRequest?->tenant_id === null ? 'Super Admin platform' : 'Admin Tenant';

        return redirect()->route('bookings.show', $booking)->with(
            'success',
            $wasPaid
                ? 'Pesanan dibatalkan. Permintaan pengembalian dana dicatat dan akan diproses oleh '.$refundOwner.'.'
                : 'Pesanan berhasil dibatalkan.'
        );
    }
}
