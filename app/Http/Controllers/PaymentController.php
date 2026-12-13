<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\TenantPaymentSetting;
use App\Services\BookingService;
use App\Services\MidtransTenantQrisGateway;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function show(Booking $booking, BookingService $service): View|RedirectResponse
    {
        if (! $service->hasAccess($booking)) {
            return $this->denied();
        }

        $service->expireIfNeeded($booking);
        $booking->load(['items.ticketType.destination', 'payment.attempts']);

        if ($booking->status === 'paid') {
            return redirect()->route('bookings.show', $booking);
        }

        $tenantId = $booking->payment?->tenant_id
            ?? $booking->items->first()?->tenant_id;

        $paymentSetting = $tenantId
            ? TenantPaymentSetting::query()
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->first()
            : null;
        $attempt = $booking->payment?->attempts
            ->where('status', 'pending')
            ->sortByDesc('id')
            ->first();
        $isMidtransCharge = $attempt?->provider_name === 'midtrans';

        return view('bookings.payment', [
            'booking' => $booking,
            'canSimulate' => app()->environment(['local', 'testing'])
                && $attempt?->provider_name === 'fake-qris-gateway',
            'paymentSetting' => $paymentSetting,
            'isMidtransSandbox' => $isMidtransCharge
                && ! (bool) config('services.midtrans.is_production'),
            'paymentStatusUrl' => route('api.payments.show', [
                'payment_reference' => $booking->payment->payment_reference,
                'booking_code' => $booking->booking_code,
                'email' => $booking->customer_email,
            ]),
            'qrisImageUrl' => $attempt?->provider_name === 'midtrans'
                && filled($attempt->qr_code_url)
                ? route('payment.qris.image', $booking)
                : null,
        ]);
    }

    public function qrisImage(
        Booking $booking,
        BookingService $service,
        MidtransTenantQrisGateway $gateway,
    ): Response|RedirectResponse {
        if (! $service->hasAccess($booking)) {
            return $this->denied();
        }

        $service->expireIfNeeded($booking);
        $booking->refresh()->load('payment.attempts');

        abort_unless($booking->status === 'pending_payment', 404);

        $attempt = $booking->payment?->attempts
            ->where('provider_name', 'midtrans')
            ->where('status', 'pending')
            ->sortByDesc('id')
            ->first();

        abort_unless($attempt?->qr_code_url, 404);

        $image = $gateway->fetchQrCode($attempt->qr_code_url);

        return response($image->body(), 200, [
            'Content-Type' => $image->header('Content-Type'),
            'Content-Disposition' => 'inline; filename="QRIS-'.$booking->booking_code.'.png"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadQris(
        Booking $booking,
        BookingService $service,
        MidtransTenantQrisGateway $gateway,
    ): RedirectResponse|Response|StreamedResponse {
        if (! $service->hasAccess($booking)) {
            return $this->denied();
        }

        $service->expireIfNeeded($booking);
        $booking->refresh();

        abort_unless($booking->status === 'pending_payment', 404);

        $payment = $booking->payment;
        abort_unless($payment, 404);

        $attempt = $payment->attempts()
            ->where('provider_name', 'midtrans')
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        if ($attempt?->qr_code_url) {
            $image = $gateway->fetchQrCode($attempt->qr_code_url);

            return response($image->body(), 200, [
                'Content-Type' => $image->header('Content-Type'),
                'Content-Disposition' => 'attachment; filename="QRIS-'.$booking->booking_code.'.png"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $setting = TenantPaymentSetting::query()
            ->where('tenant_id', $payment->tenant_id)
            ->where('status', 'active')
            ->first();

        abort_unless(
            $setting?->qris_image_path
            && Storage::disk('public')->exists($setting->qris_image_path),
            404,
        );

        $extension = pathinfo($setting->qris_image_path, PATHINFO_EXTENSION);
        $filename = 'QRIS-'.$booking->booking_code.'.'.$extension;

        return Storage::disk('public')->download(
            $setting->qris_image_path,
            $filename,
        );
    }

    /**
     * Simulasi pembayaran berhasil (hanya di environment local/testing).
     * Untuk produksi, panggil BookingService::markAsPaid() dari webhook payment gateway
     * setelah memverifikasi signature notifikasinya.
     */
    public function simulate(Booking $booking, BookingService $service): RedirectResponse
    {
        if (! $service->hasAccess($booking)) {
            return $this->denied();
        }

        abort_unless(app()->environment(['local', 'testing']), 404);

        $payment = $booking->payment()->with('attempts')->first();
        if (! $payment) {
            abort(404);
        }

        abort_if($payment->status !== 'pending', 409);

        $attempt = $payment->attempts()
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        abort_if(! $attempt || $attempt->expires_at->isPast(), 410);
        abort_if($attempt->provider_name !== 'fake-qris-gateway', 404);

        try {
            $service->markAsPaid($booking);
        } catch (DomainException $e) {
            return redirect()->route('payment.show', $booking)->with('error', $e->getMessage());
        }

        return redirect()->route('bookings.show', $booking)
            ->with('success', 'Pembayaran berhasil! Tiket Anda sudah terbit.');
    }

    private function denied(): RedirectResponse
    {
        return redirect()->route('bookings.lookup')
            ->with('error', 'Masukkan kode pesanan dan email untuk mengakses pesanan Anda.');
    }
}
