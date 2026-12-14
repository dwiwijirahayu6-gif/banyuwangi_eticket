<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('ticket_types')
            ->whereIn('category', ['Tiket Masuk', 'Tiket Wisatawan Lokal', 'Tiket Mancanegara'])
            ->where('price', '<=', 20000)
            ->update([
                'name' => 'Tiket Wisatawan Lokal',
                'category' => 'Tiket Wisatawan Lokal',
                'price' => 15000,
                'updated_at' => now(),
            ]);

        DB::table('ticket_types')
            ->whereIn('category', ['Tiket Masuk', 'Tiket Wisatawan Mancanegara'])
            ->where('price', '>=', 50000)
            ->update([
                'name' => 'Tiket Wisatawan Mancanegara',
                'category' => 'Tiket Wisatawan Mancanegara',
                'price' => 50000,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Category and price values are normalized for user-facing ticket entry.
    }
};
