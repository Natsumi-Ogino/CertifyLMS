<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Services\GoogleCalendar\GoogleOAuthToken;
use Carbon\CarbonInterface;

interface GoogleCalendarGatewayContract
{
    public function authorizationUrl(string $state): string;

    public function exchangeAuthorizationCode(string $code): GoogleOAuthToken;

    /**
     * @return array<int, array{start: CarbonInterface, end: CarbonInterface}>
     */
    public function busyIntervals(
        GoogleCalendarCredential $credential,
        CarbonInterface $start,
        CarbonInterface $end,
    ): array;

    public function createMeetingEvent(GoogleCalendarCredential $credential, Meeting $meeting): string;

    public function deleteMeetingEvent(GoogleCalendarCredential $credential, string $eventId): void;

    public function revoke(GoogleCalendarCredential $credential): void;
}
