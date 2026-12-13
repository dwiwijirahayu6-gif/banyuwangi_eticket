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

    public function assignRole(User $user, Tenant $tenant): bool
    {
        return $user->role === 'super_admin';
    }
}
