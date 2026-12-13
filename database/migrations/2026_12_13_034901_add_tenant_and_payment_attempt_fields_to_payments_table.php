<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('booking_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('checkout_idempotency_key', 100)->nullable()->after('payment_reference')->unique();
            $table->timestamp('expires_at')->nullable()->after('gross_amount');
            $table->unique('booking_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['checkout_idempotency_key']);
            $table->dropUnique(['booking_id']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['checkout_idempotency_key', 'expires_at']);
        });
    }
};
