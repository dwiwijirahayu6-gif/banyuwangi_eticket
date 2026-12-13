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
        Schema::table('platform_commissions', function (Blueprint $table) {
            $table->timestamp('voided_at')->nullable()->after('settled_at');
            $table->decimal('credit_applied_amount', 19, 4)->default(0)->after('commission_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('platform_commissions', function (Blueprint $table) {
            $table->dropColumn(['voided_at', 'credit_applied_amount']);
        });
    }
};
