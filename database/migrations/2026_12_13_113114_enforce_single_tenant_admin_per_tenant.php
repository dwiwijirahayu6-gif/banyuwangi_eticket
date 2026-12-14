<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('tenants')->orderBy('id')->pluck('id') as $tenantId) {
            $fieldOfficerIds = DB::table('user_tenant_roles')
                ->join('users', 'users.id', '=', 'user_tenant_roles.user_id')
                ->where('user_tenant_roles.tenant_id', $tenantId)
                ->where('users.role', 'field_officer')
                ->pluck('user_tenant_roles.user_id')
                ->merge(
                    DB::table('users')
                        ->where('tenant_id', $tenantId)
                        ->where('role', 'field_officer')
                        ->pluck('id')
                )
                ->unique()
                ->values();

            foreach ($fieldOfficerIds as $fieldOfficerId) {
                DB::table('users')
                    ->where('id', $fieldOfficerId)
                    ->update(['tenant_id' => null]);

                $fieldOfficerMembership = DB::table('user_tenant_roles')
                    ->where('user_id', $fieldOfficerId)
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($fieldOfficerMembership) {
                    DB::table('user_tenant_roles')
                        ->where('id', $fieldOfficerMembership->id)
                        ->update([
                            'role' => 'field_officer',
                            'updated_at' => now(),
                        ]);
                } else {
                    DB::table('user_tenant_roles')->insert([
                        'user_id' => $fieldOfficerId,
                        'tenant_id' => $tenantId,
                        'role' => 'field_officer',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $directAdminId = DB::table('users')
                ->where('tenant_id', $tenantId)
                ->where('role', 'tenant_admin')
                ->orderBy('id')
                ->value('id');
            $directUserId = DB::table('users')
                ->where('tenant_id', $tenantId)
                ->where('role', '!=', 'field_officer')
                ->orderBy('id')
                ->value('id');
            $membershipUserId = DB::table('user_tenant_roles')
                ->join('users', 'users.id', '=', 'user_tenant_roles.user_id')
                ->where('user_tenant_roles.tenant_id', $tenantId)
                ->where('users.role', '!=', 'field_officer')
                ->where(function ($query) use ($tenantId): void {
                    $query->whereNull('users.tenant_id')
                        ->orWhere('users.tenant_id', $tenantId);
                })
                ->orderBy('user_tenant_roles.id')
                ->value('user_tenant_roles.user_id');
            $adminUserId = $directAdminId ?? $directUserId ?? $membershipUserId;

            if ($adminUserId === null) {
                continue;
            }

            $adminUserId = (int) $adminUserId;
            $directUsers = DB::table('users')
                ->where('tenant_id', $tenantId)
                ->get(['id', 'role']);

            foreach ($directUsers as $directUser) {
                if ((int) $directUser->id === $adminUserId) {
                    continue;
                }

                DB::table('users')
                    ->where('id', $directUser->id)
                    ->update([
                        'tenant_id' => null,
                        'role' => $directUser->role === 'tenant_admin' ? 'customer' : $directUser->role,
                    ]);
            }

            $adminUser = DB::table('users')->where('id', $adminUserId)->first(['role', 'tenant_id']);
            DB::table('users')
                ->where('id', $adminUserId)
                ->update([
                    'tenant_id' => $tenantId,
                    'role' => $adminUser?->role === 'super_admin' ? 'super_admin' : 'tenant_admin',
                ]);

            DB::table('user_tenant_roles')
                ->where('tenant_id', $tenantId)
                ->whereNotIn('user_id', $fieldOfficerIds->push($adminUserId)->all())
                ->delete();

            $membership = DB::table('user_tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $adminUserId)
                ->first();

            if ($membership) {
                DB::table('user_tenant_roles')
                    ->where('id', $membership->id)
                    ->update([
                        'role' => 'tenant_admin',
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('user_tenant_roles')->insert([
                    'user_id' => $adminUserId,
                    'tenant_id' => $tenantId,
                    'role' => 'tenant_admin',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('tenant_id');
        });

    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_tenant_id_unique');
        });

        // Removed tenant-admin accounts and memberships cannot be reconstructed.
    }
};
