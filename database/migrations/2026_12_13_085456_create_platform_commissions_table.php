<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('period_month');
            $table->decimal('gross_amount', 19, 4);
            $table->decimal('commission_rate', 6, 4);
            $table->decimal('commission_amount', 19, 4);
            $table->enum('status', ['pending', 'paid'])->default('pending');
            $table->foreignId('settled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['period_month', 'tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_commissions');
    }
};
