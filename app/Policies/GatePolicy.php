<?php

namespace App\Policies;

use App\Models\Gate;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class GatePolicy
{
    private function ownedByActiveTenant(Gate $gate): bool
    {
        $tenantId = app(TenantContext::class)->idOrNull();

        if ($tenantId === null) {
            return false;
        }

        $gate->loadMissing('destination');

        return (int) $gate->destination?->tenant_id === $tenantId;
    }

    public function viewAny(User $user): bool
    {
        if (app(TenantContext::class)->has()) {
            return $user->isActive()
                && in_array($user->role, ['tenant_admin', 'field_officer'], true);
        }

        return false;
    }

    public function view(User $user, Gate $gate): bool
    {
        if (app(TenantContext::class)->has()) {
            return $user->isActive() && $this->ownedByActiveTenant($gate);
        }

        return false;
    }

    public function create(User $user): bool
    {
        if (app(TenantContext::class)->has()) {
            return $user->isActive() && $user->role === 'tenant_admin';
        }

        return false;
    }

    public function update(User $user, Gate $gate): bool
    {
        if (app(TenantContext::class)->has()) {
            return $user->isActive()
                && $user->role === 'tenant_admin'
                && $this->ownedByActiveTenant($gate);
        }

        return false;
    }

    public function rotateQr(User $user, Gate $gate): bool
    {
        if (app(TenantContext::class)->has()) {
            return $user->isActive()
                && $user->role === 'tenant_admin'
                && $this->ownedByActiveTenant($gate);
        }

        return false;
    }
}
