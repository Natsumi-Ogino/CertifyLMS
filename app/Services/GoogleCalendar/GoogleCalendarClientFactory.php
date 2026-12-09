<?php

declare(strict_types=1);

namespace App\Services\GoogleCalendar;

use App\Services\Contracts\GoogleCalendarClientFactoryContract;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendarApi;
use RuntimeException;

final class GoogleCalendarClientFactory implements GoogleCalendarClientFactoryContract
{
    public function make(): GoogleClient
    {
        $clientId = (string) config('services.google_calendar.client_id');
        $clientSecret = (string) config('services.google_calendar.client_secret');
        $redirectUri = (string) config('services.google_calendar.redirect_uri');

        if ($clientId === '' || $clientSecret === '' || $redirectUri === '') {
            throw new RuntimeException('GoogleカレンダーOAuth設定が未設定です。');
        }

        $client = new GoogleClient;
        $client->setApplicationName((string) config('app.name'));
        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);
        $client->setRedirectUri($redirectUri);
        $client->addScope([
            GoogleCalendarApi::CALENDAR_EVENTS_OWNED,
            GoogleCalendarApi::CALENDAR_FREEBUSY,
        ]);

        return $client;
    }
}
