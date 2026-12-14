<?php

namespace App\Services\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UnifiedRegistrationService
{
    /**
     * Daftarkan akun wisatawan (customer).
     *
     * @param  array{name: string, email: string, password: string}  $validated
     */
    public function registerCustomer(array $validated): User
    {
        return User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'customer',
            'status' => 'active',
        ]);
    }

    /**
     * Daftarkan akun pengelola destinasi beserta tenant berstatus menunggu aktivasi.
     *
     * @param  array{name: string, email: string, password: string}  $validated
     */
    public function registerTenant(array $validated): User
    {
        return DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => 'tenant_admin',
                'status' => 'active',
            ]);

            do {
                $code = 'TEN-'.Str::upper(Str::random(10));
            } while (Tenant::query()->where('code', $code)->exists());

            $tenant = Tenant::create([
                'name' => $validated['name'],
                'code' => $code,
                'status' => 'inactive',
            ]);

            $user->forceFill(['tenant_id' => $tenant->id])->save();

            UserTenantRole::create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role' => 'tenant_admin',
            ]);

            return $user;
        });
    }
}
