<?php

namespace App\Modules\Ordering\Data;

use App\Models\Booking;

final readonly class CheckoutResult
{
    public function __construct(
        public Booking $booking,
        public ?string $trackingToken,
        public bool $isReplay = false,
    ) {}
}
