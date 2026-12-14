<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('user_tenant_roles', function (Blueprint $table) {
            $table->unique(['user_id', 'tenant_id', 'role']);
        });

        Schema::table('user_tenant_roles', function (Blueprint $table) {
            $table->dropUnique('user_tenant_roles_user_id_tenant_id_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasMultipleRoles = DB::table('user_tenant_roles')
            ->select('user_id', 'tenant_id')
            ->groupBy('user_id', 'tenant_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleRoles) {
            throw new RuntimeException(
                'Cannot restore one-role-per-tenant constraint while users have multiple tenant roles.',
            );
        }

        Schema::table('user_tenant_roles', function (Blueprint $table) {
            $table->unique(['user_id', 'tenant_id']);
        });

        Schema::table('user_tenant_roles', function (Blueprint $table) {
            $table->dropUnique('user_tenant_roles_user_id_tenant_id_role_unique');
        });
    }
};
