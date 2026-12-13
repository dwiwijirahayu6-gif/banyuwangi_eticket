<?php

namespace App\Services;

use App\Models\Payment;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class MidtransNotificationService
{
    /**
     * @param  array<string, mixed>  $notification
     */
    public function verifySignature(array $notification): bool
    {
        $signatureSecretKey = config('services.midtrans.signature_secret_key');
        $signature = $notification['signature_key'] ?? null;

        if (
            ! is_string($signatureSecretKey)
            || $signatureSecretKey === ''
            || ! is_string($signature)
            || ! is_string($notification['order_id'] ?? null)
            || ! is_string($notification['status_code'] ?? null)
            || ! is_string($notification['gross_amount'] ?? null)
        ) {
            return false;
        }

        $expectedSignature = hash(
            'sha512',
            $notification['order_id'].$notification['status_code']
                .$notification['gross_amount'].$signatureSecretKey,
        );

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * @param  array<string, mixed>  $notification
     */
    public function process(array $notification): void
    {
        if (! $this->verifySignature($notification)) {
            throw new DomainException('Signature notifikasi Midtrans tidak valid.');
        }

        if (($notification['currency'] ?? null) !== 'IDR') {
            throw new DomainException('Mata uang notifikasi Midtrans tidak sesuai.');
        }

        $configuredMerchantId = config('services.midtrans.merchant_id');
        if (
            is_string($configuredMerchantId)
            && $configuredMerchantId !== ''
            && ($notification['merchant_id'] ?? null) !== $configuredMerchantId
        ) {
            throw new DomainException('Merchant ID notifikasi Midtrans tidak sesuai.');
        }

        $payment = Payment::query()
            ->where('payment_reference', $notification['order_id'])
            ->first();

        if (! $payment) {
            throw new ModelNotFoundException('Pembayaran untuk notifikasi Midtrans tidak ditemukan.');
        }

        if (
            number_format((float) $payment->gross_amount, 2, '.', '')
            !== number_format((float) $notification['gross_amount'], 2, '.', '')
        ) {
            throw new DomainException('Nominal notifikasi Midtrans tidak sesuai dengan tagihan.');
        }

        if (($notification['payment_type'] ?? null) !== 'qris') {
            throw new DomainException('Jenis pembayaran notifikasi Midtrans bukan QRIS.');
        }

        $transactionId = $notification['transaction_id'] ?? null;
        $transactionStatus = $notification['transaction_status'] ?? null;

        if (! is_string($transactionId) || ! is_string($transactionStatus)) {
            throw new DomainException('Data transaksi notifikasi Midtrans tidak lengkap.');
        }

        $attempt = $payment->attempts()
            ->where('provider_name', 'midtrans')
            ->where('provider_reference', $transactionId)
            ->first();

        if (! $attempt) {
            throw new DomainException('Transaksi Midtrans tidak cocok dengan percobaan pembayaran.');
        }

        DB::transaction(function () use ($payment, $notification, $transactionId, $transactionStatus): void {
            $event = $payment->events()->firstOrCreate(
                [
                    'provider_event_id' => $transactionId.':'.$transactionStatus,
                ],
                [
                    'event_type' => 'midtrans.'.$transactionStatus,
                    'payload_json' => $notification,
                    'signature' => $notification['signature_key'],
                    'processed_at' => now(),
                ],
            );

            if (! $event->wasRecentlyCreated) {
                return;
            }

            $booking = $payment->booking()->firstOrFail();

            if ($transactionStatus === 'settlement') {
                if (($notification['fraud_status'] ?? null) !== 'accept') {
                    throw new DomainException('Status risiko pembayaran Midtrans belum diterima.');
                }

                app(BookingService::class)->markAsPaid($booking);
            } elseif ($transactionStatus === 'expire') {
                app(BookingService::class)->expireFromPaymentProvider($booking);
            } elseif (in_array($transactionStatus, ['cancel', 'deny'], true)) {
                app(BookingService::class)->failPaymentFromProvider(
                    $booking,
                    'Pembayaran '.$transactionStatus.' oleh Midtrans.',
                );
            }
        });
    }
}
