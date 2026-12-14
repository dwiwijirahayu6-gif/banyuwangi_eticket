<?php

namespace Database\Factories;

use App\Models\Booking;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_code' => 'BOOK-'.fake()->unique()->numerify('######'),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->unique()->safeEmail(),
            'customer_phone' => fake()->numerify('08##########'),
            'total_amount' => fake()->numberBetween(10000, 500000),
            'status' => 'pending_payment',
            'visit_date' => now()->addDay()->toDateString(),
            'expires_at' => now()->addMinutes(30),
        ];
    }
}
