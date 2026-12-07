<?php

declare(strict_types=1);

namespace App\Services\Stripe;

final readonly class CheckoutSessionResult
{
    public function __construct(
        public string $id,
        public string $url,
    ) {}
}
