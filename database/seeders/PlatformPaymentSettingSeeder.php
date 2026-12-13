<?php

namespace Database\Seeders;

use App\Models\PlatformPaymentSetting;
use Illuminate\Database\Seeder;

class PlatformPaymentSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        PlatformPaymentSetting::query()->firstOrCreate([
            'setting_key' => PlatformPaymentSetting::COMMISSION_QRIS_KEY,
        ]);
    }
}
