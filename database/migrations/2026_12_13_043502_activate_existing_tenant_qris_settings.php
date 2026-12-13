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
        if (! Schema::hasTable('tenant_payment_settings')) {
            return;
        }

        DB::table('tenant_payment_settings')
            ->where('status', 'pending')
            ->whereNotNull('qris_payload')
            ->update([
                'status' => 'active',
                'verified_at' => null,
                'verified_by_user_id' => null,
            ]);

        Schema::table('tenant_payment_settings', function (Blueprint $table) {
            $table->enum('status', ['active', 'rejected', 'suspended'])
                ->default('active')
                ->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('tenant_payment_settings')) {
            return;
        }

        Schema::table('tenant_payment_settings', function (Blueprint $table) {
            $table->enum('status', ['pending', 'active', 'rejected', 'suspended'])
                ->default('pending')
                ->change();
        });
    }
};
