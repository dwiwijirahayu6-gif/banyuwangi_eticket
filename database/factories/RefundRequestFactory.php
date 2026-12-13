<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\RefundRequest;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RefundRequest>
 */
class RefundRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'tenant_id' => Tenant::factory(),
            'method' => fake()->randomElement(['bank_transfer', 'e_wallet']),
            'provider' => fake()->randomElement(['BCA', 'DANA']),
            'account_holder' => fake()->name(),
            'account_identifier' => fake()->numerify('############'),
            'refund_amount' => fake()->numberBetween(10000, 500000),
            'status' => 'pending',
            'processed_by_user_id' => null,
            'processed_at' => null,
            'transfer_reference' => null,
        ];
    }
}
