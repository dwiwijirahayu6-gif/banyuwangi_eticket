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
        Schema::create('tenant_payment_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('merchant_name', 150)->nullable();
            $table->string('nmid', 30)->nullable();
            $table->text('qris_payload')->nullable();
            $table->enum('mode', ['static', 'sandbox', 'dynamic'])->default('static');
            $table->enum('status', ['pending', 'active', 'rejected', 'suspended'])->default('pending');
            $table->text('verification_note')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_payment_settings');
    }
};
