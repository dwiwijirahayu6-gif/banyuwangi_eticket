<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    // Super Admin bisa melihat semua tenant
    public function viewAny(User $user): bool
    {
        return $user->role === 'super_admin';
    }

    // Super Admin bisa membuat tenant baru
    public function create(User $user): bool
    {
        return $user->role === 'super_admin';
    }

    // Super Admin bisa update tenant apa saja
    public function update(User $user, Tenant $tenant): bool
    {
        return $user->role === 'super_admin';
    }

    public function scheduleCommission(User $user, Tenant $tenant): bool
    {
        return $user->role === 'super_admin';
    }

    public function manageBank(User $user, Tenant $tenant): bool
    {
        return $user->role === 'super_admin';
    }

    public function managePayment(User $user, Tenant $tenant): bool
    {
        if (! $user->isActive() || ! in_array($tenant->status, ['active', 'inactive'], true)) {
            return false;
        }

        if ($user->role === 'tenant_admin' && (int) $user->tenant_id === $tenant->id) {
            return true;
        }

        return $user->tenantRoles()
            ->where('tenant_id', $tenant->id)
            ->where('role', 'tenant_admin')
            ->exists();
    }

    public function manageTenantSettings(User $user, Tenant $tenant): bool
    {
        return $this->isTenantAdmin($user, $tenant);
    }

    private function isTenantAdmin(User $user, Tenant $tenant): bool
    {
        if (! $user->isActive() || ! in_array($tenant->status, ['active', 'inactive'], true)) {
            return false;
        }

        if ($user->role === 'tenant_admin' && (int) $user->tenant_id === $tenant->id) {
            return true;
        }

        return $user->tenantRoles()
            ->where('tenant_id', $tenant->id)
            ->where('role', 'tenant_admin')
            ->exists();
    }
}
