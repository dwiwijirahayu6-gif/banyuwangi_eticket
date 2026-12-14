<?php

namespace App\Data;

use DateTimeImmutable;

final readonly class PaymentChargeRequest
{
    public function __construct(
        public int $bookingId,
        public int $amountInRupiah,
        public string $reference,
        public DateTimeImmutable $expiresAt,
    ) {}
}
