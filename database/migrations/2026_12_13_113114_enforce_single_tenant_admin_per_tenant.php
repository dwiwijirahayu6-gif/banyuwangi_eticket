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
            $directAdminId = DB::table('users')
                ->where('tenant_id', $tenantId)
                ->where('role', 'tenant_admin')
                ->orderBy('id')
                ->value('id');
            $directUserId = DB::table('users')
                ->where('tenant_id', $tenantId)
                ->orderBy('id')
                ->value('id');
            $membershipUserId = DB::table('user_tenant_roles')
                ->where('tenant_id', $tenantId)
                ->orderBy('id')
                ->value('user_id');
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
                    if ($directUser->role !== 'super_admin') {
                        DB::table('users')
                            ->where('id', $adminUserId)
                            ->update(['role' => 'tenant_admin']);
                    }

                    continue;
                }

                DB::table('users')
                    ->where('id', $directUser->id)
                    ->update([
                        'tenant_id' => null,
                        'role' => $directUser->role === 'tenant_admin' ? 'customer' : $directUser->role,
                    ]);
            }

            DB::table('user_tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('user_id', '!=', $adminUserId)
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

        Schema::table('user_tenant_roles', function (Blueprint $table): void {
            $table->unique('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_tenant_roles', function (Blueprint $table): void {
            $table->dropUnique('user_tenant_roles_tenant_id_unique');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_tenant_id_unique');
        });

        // Removed tenant-admin accounts and memberships cannot be reconstructed.
    }
};
