<?php

namespace App\Providers;

use App\Contracts\TenantPaymentGateway;
use App\Services\MidtransTenantQrisGateway;
use App\Services\StaticTenantQrisGateway;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Registrasi konteks tenant terpusat
        $this->app->scoped(TenantContext::class, function () {
            return new TenantContext;
        });

        $this->app->bind(TenantPaymentGateway::class, function ($app): TenantPaymentGateway {
            return match (config('services.payment_gateway')) {
                'midtrans' => $app->make(MidtransTenantQrisGateway::class),
                'static_qris' => $app->make(StaticTenantQrisGateway::class),
                default => throw new LogicException('Unsupported PAYMENT_GATEWAY configuration.'),
            };
        });
    }

    public function boot(): void
    {
        //
    }
}
