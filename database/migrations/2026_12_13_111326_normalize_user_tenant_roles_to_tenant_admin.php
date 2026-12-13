<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $memberships = DB::table('user_tenant_roles')
            ->select('user_id', 'tenant_id')
            ->groupBy('user_id', 'tenant_id')
            ->get();

        foreach ($memberships as $membership) {
            $membershipIds = DB::table('user_tenant_roles')
                ->where('user_id', $membership->user_id)
                ->where('tenant_id', $membership->tenant_id)
                ->orderBy('id')
                ->pluck('id');

            $keepId = $membershipIds->shift();

            DB::table('user_tenant_roles')
                ->whereIn('id', $membershipIds)
                ->delete();

            DB::table('user_tenant_roles')
                ->where('id', $keepId)
                ->update([
                    'role' => 'tenant_admin',
                    'updated_at' => now(),
                ]);
        }

        Schema::table('user_tenant_roles', function (Blueprint $table): void {
            $table->dropUnique('user_tenant_roles_user_id_tenant_id_role_unique');
        });

        Schema::table('user_tenant_roles', function (Blueprint $table): void {
            $table->unique(['user_id', 'tenant_id']);
        });
    }

    public function down(): void
    {
        // Previous individual role assignments cannot be reconstructed.
        Schema::table('user_tenant_roles', function (Blueprint $table): void {
            $table->dropUnique('user_tenant_roles_user_id_tenant_id_unique');
        });

        Schema::table('user_tenant_roles', function (Blueprint $table): void {
            $table->unique(['user_id', 'tenant_id', 'role']);
        });
    }
};
