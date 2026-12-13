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
        Schema::table('tenant_payment_settings', function (Blueprint $table) {
            $table->string('qris_image_path', 255)->nullable()->after('qris_payload');
            $table->string('qris_image_original_name', 255)->nullable()->after('qris_image_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenant_payment_settings', function (Blueprint $table) {
            $table->dropColumn([
                'qris_image_path',
                'qris_image_original_name',
            ]);
        });
    }
};
