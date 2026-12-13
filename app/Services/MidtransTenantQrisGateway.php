<?php

namespace App\Services;

use App\Contracts\TenantPaymentGateway;
use App\Data\PaymentChargeRequest;
use App\Data\QrisCharge;
use App\Models\Tenant;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

final class MidtransTenantQrisGateway implements TenantPaymentGateway
{
    public function createQrisCharge(Tenant $tenant, PaymentChargeRequest $request): QrisCharge
    {
        $serverKey = $this->serverKey();
        $baseUrl = rtrim((string) config('services.midtrans.base_url'), '/');
        $minutesUntilExpiry = max(
            1,
            (int) ceil(($request->expiresAt->getTimestamp() - time()) / 60),
        );

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->post($baseUrl.'/v2/charge', [
                    'payment_type' => 'qris',
                    'transaction_details' => [
                        'order_id' => $request->reference,
                        'gross_amount' => $request->amountInRupiah,
                    ],
                    'custom_expiry' => [
                        'order_time' => Carbon::now(BookingService::TIMEZONE)
                            ->format('Y-m-d H:i:s O'),
                        'expiry_duration' => $minutesUntilExpiry,
                        'unit' => 'minute',
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw new DomainException(
                'Layanan pembayaran Midtrans tidak dapat dihubungi. Silakan coba kembali.',
                previous: $exception,
            );
        }

        if (! $response->successful()) {
            throw new DomainException(
                'Midtrans gagal membuat tagihan QRIS. Silakan coba kembali.',
            );
        }

        $charge = $response->json();
        if (
            ! is_array($charge)
            || (string) ($charge['status_code'] ?? '') !== '201'
            || ! is_string($charge['transaction_id'] ?? null)
            || blank($charge['transaction_id'])
        ) {
            throw new DomainException(
                'Respons Midtrans tidak valid saat membuat tagihan QRIS.',
            );
        }

        $qrCodeUrl = $this->trustedQrCodeUrl($charge['actions'] ?? []);
        $expiresAt = is_string($charge['expiry_time'] ?? null)
            ? Carbon::parse($charge['expiry_time'], BookingService::TIMEZONE)->toDateTimeImmutable()
            : $request->expiresAt;

        return new QrisCharge(
            payload: '',
            providerReference: $charge['transaction_id'],
            expiresAt: $expiresAt,
            qrCodeUrl: $qrCodeUrl,
        );
    }

    public function fetchQrCode(string $url): Response
    {
        $serverKey = $this->serverKey();
        $trustedUrl = $this->validateQrCodeUrl($url);

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->accept('image/png')
                ->connectTimeout(3)
                ->timeout(10)
                ->get($trustedUrl);
        } catch (ConnectionException $exception) {
            throw new DomainException(
                'QR pembayaran tidak dapat diambil dari Midtrans.',
                previous: $exception,
            );
        }

        if (! $response->successful()) {
            throw new DomainException('Midtrans gagal mengirim gambar QR pembayaran.');
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if (! in_array($contentType, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new DomainException('Midtrans mengirim format gambar QR yang tidak valid.');
        }

        return $response;
    }

    public function name(): string
    {
        return 'midtrans';
    }

    public function isSandbox(): bool
    {
        return ! (bool) config('services.midtrans.is_production');
    }

    private function serverKey(): string
    {
        $serverKey = config('services.midtrans.server_key');

        if (! is_string($serverKey) || trim($serverKey) === '') {
            throw new DomainException('Server Key Midtrans platform belum dikonfigurasi.');
        }

        return $serverKey;
    }

    private function trustedQrCodeUrl(mixed $actions): string
    {
        if (is_array($actions)) {
            foreach ($actions as $action) {
                if (
                    is_array($action)
                    && ($action['name'] ?? null) === 'generate-qr-code'
                    && is_string($action['url'] ?? null)
                ) {
                    return $this->validateQrCodeUrl($action['url']);
                }
            }
        }

        throw new DomainException('Midtrans tidak menyertakan URL gambar QR pembayaran.');
    }

    private function validateQrCodeUrl(string $url): string
    {
        $urlParts = parse_url($url);
        $baseParts = parse_url((string) config('services.midtrans.base_url'));

        if (
            ! is_array($urlParts)
            || ! is_array($baseParts)
            || ($urlParts['scheme'] ?? null) !== 'https'
            || strtolower((string) ($urlParts['host'] ?? '')) !== strtolower((string) ($baseParts['host'] ?? ''))
            || ! str_starts_with((string) ($urlParts['path'] ?? ''), '/v2/qris/')
        ) {
            throw new DomainException('URL gambar QR dari Midtrans tidak valid.');
        }

        return $url;
    }
}
