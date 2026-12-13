<?php

namespace App\Contracts;

use App\Data\PaymentChargeRequest;
use App\Data\QrisCharge;
use App\Models\Tenant;

interface TenantPaymentGateway
{
    public function createQrisCharge(Tenant $tenant, PaymentChargeRequest $request): QrisCharge;

    public function name(): string;

    public function isSandbox(): bool;
}
