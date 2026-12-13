<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('status', 30)->default('pending')->change();
        });

        DB::table('payments')->where('status', 'settlement')->update(['status' => 'paid']);
        DB::table('payments')->where('status', 'expire')->update(['status' => 'expired']);
        DB::table('payments')->where('status', 'cancel')->update(['status' => 'cancelled']);
    }

    public function down(): void
    {
        //
    }
};
