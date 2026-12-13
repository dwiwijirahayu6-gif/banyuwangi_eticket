<?php

namespace App\Policies;

use App\Models\TicketType;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class TicketTypePolicy
{
    private function ownedByActiveTenant(TicketType $ticketType): bool
    {
        return $ticketType->tenant_id === app(TenantContext::class)->idOrNull();
    }

    public function create(User $user): bool
    {
        return $user->isActive()
            && $user->role === 'tenant_admin'
            && app(TenantContext::class)->has();
    }

    public function view(User $user, TicketType $ticketType): bool
    {
        return $user->isActive() && $this->ownedByActiveTenant($ticketType);
    }

    public function update(User $user, TicketType $ticketType): bool
    {
        return $user->isActive()
            && $user->role === 'tenant_admin'
            && $this->ownedByActiveTenant($ticketType);
    }

    public function delete(User $user, TicketType $ticketType): bool
    {
        return $user->isActive()
            && $user->role === 'tenant_admin'
            && $this->ownedByActiveTenant($ticketType);
    }
}
