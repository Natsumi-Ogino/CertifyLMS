<?php

declare(strict_types=1);

namespace App\Services\GoogleCalendar;

use Carbon\CarbonImmutable;

final readonly class GoogleOAuthToken
{
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken,
        public ?CarbonImmutable $expiresAt,
    ) {}
}
