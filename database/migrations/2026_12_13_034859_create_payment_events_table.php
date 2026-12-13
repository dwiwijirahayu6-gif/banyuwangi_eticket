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
        if (! Schema::hasTable('payment_events')) {
            Schema::create('payment_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
                $table->string('provider_event_id', 150);
                $table->string('event_type', 100);
                $table->json('payload_json')->nullable();
                $table->text('signature')->nullable();
                $table->timestamp('processed_at')->useCurrent();
                $table->unique(['payment_id', 'provider_event_id']);
            });

            return;
        }

        Schema::table('payment_events', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_events', 'provider_event_id')) {
                $table->string('provider_event_id', 150)->nullable();
            }
            if (! Schema::hasColumn('payment_events', 'event_type')) {
                $table->string('event_type', 100)->nullable();
            }
            if (! Schema::hasColumn('payment_events', 'payload_json')) {
                $table->json('payload_json')->nullable();
            }
            if (! Schema::hasColumn('payment_events', 'signature')) {
                $table->text('signature')->nullable();
            }
            if (! Schema::hasColumn('payment_events', 'processed_at')) {
                $table->timestamp('processed_at')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};
