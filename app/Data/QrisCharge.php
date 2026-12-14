<?php

namespace App\Data;

use DateTimeImmutable;

final readonly class QrisCharge
{
    public function __construct(
        public string $payload,
        public string $providerReference,
        public DateTimeImmutable $expiresAt,
        public ?string $qrCodeUrl = null,
    ) {}
}
