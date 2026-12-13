<?php

namespace App\Services;

use App\Contracts\TenantPaymentGateway;
use App\Data\PaymentChargeRequest;
use App\Data\QrisCharge;
use App\Models\Tenant;
use DomainException;

final class StaticTenantQrisGateway implements TenantPaymentGateway
{
    public function createQrisCharge(Tenant $tenant, PaymentChargeRequest $request): QrisCharge
    {
        $setting = $tenant->paymentSetting;

        if (! $setting || ! $setting->isActive() || blank($setting->qris_payload)) {
            throw new DomainException('Tenant belum memiliki QRIS pembayaran aktif.');
        }

        return new QrisCharge(
            payload: $setting->qris_payload,
            providerReference: $request->reference,
            expiresAt: $request->expiresAt,
        );
    }

    public function name(): string
    {
        return 'tenant-static-qris';
    }

    public function isSandbox(): bool
    {
        return false;
    }
}
