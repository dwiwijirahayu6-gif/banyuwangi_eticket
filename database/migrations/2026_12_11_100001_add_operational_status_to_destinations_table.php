<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinations', function (Blueprint $table): void {
            if (! Schema::hasColumn('destinations', 'operational_status')) {
                $table->string('operational_status', 20)
                    ->default('open')
                    ->after('operating_hours');
            }
        });
    }

    public function down(): void
    {
        Schema::table('destinations', function (Blueprint $table): void {
            if (Schema::hasColumn('destinations', 'operational_status')) {
                $table->dropColumn('operational_status');
            }
        });
    }
};
