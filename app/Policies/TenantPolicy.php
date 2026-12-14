<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'super_admin';
    }

    public function view(User $user, Tenant $tenant): bool
    {
        return $user->role === 'super_admin';
    }

    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Super Admin tidak diperbolehkan mengubah profil atau data operasional tenant.
     */
    public function update(User $user, Tenant $tenant): bool
    {
        return false;
    }

    public function updateStatus(User $user, Tenant $tenant): bool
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
        if (
            ! $user->isActive()
            || $user->role === 'field_officer'
            || ! in_array($tenant->status, ['active', 'inactive'], true)
        ) {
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
        if (
            ! $user->isActive()
            || $user->role === 'field_officer'
            || ! in_array($tenant->status, ['active', 'inactive'], true)
        ) {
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
