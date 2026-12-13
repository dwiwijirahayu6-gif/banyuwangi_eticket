<?php

namespace Database\Factories;

use App\Models\PlatformPaymentSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformPaymentSetting>
 */
class PlatformPaymentSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'setting_key' => PlatformPaymentSetting::COMMISSION_QRIS_KEY,
            'qris_image_path' => 'platform/commission-qris/'.fake()->uuid().'.png',
        ];
    }
}
