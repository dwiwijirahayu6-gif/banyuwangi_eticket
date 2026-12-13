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
        if (! Schema::hasTable('platform_commission_credits')) {
            Schema::create('platform_commission_credits', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('platform_commission_id')->unique()->constrained()->cascadeOnDelete();
                $table->date('available_from_period');
                $table->decimal('credit_amount', 19, 4);
                $table->decimal('remaining_amount', 19, 4);
                $table->timestamps();

                $table->index(
                    ['tenant_id', 'available_from_period'],
                    'pc_credits_tenant_period_idx',
                );
            });
        }

        $indexNames = array_column(Schema::getIndexes('platform_commission_credits'), 'name');

        if (! in_array('pc_credits_tenant_period_idx', $indexNames, true)) {
            Schema::table('platform_commission_credits', function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'available_from_period'],
                    'pc_credits_tenant_period_idx',
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_commission_credits');
    }
};
