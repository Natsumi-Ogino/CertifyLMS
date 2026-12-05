<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GoogleCalendar;

use App\Services\GoogleCalendar\GoogleCalendarGateway;
use Google\Service\Calendar as GoogleCalendarApi;
use RuntimeException;
use Tests\TestCase;

class GoogleCalendarGatewayTest extends TestCase
{
    public function test_authorization_url_contains_security_and_offline_access_parameters(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'redirect_uri' => 'http://localhost:8000/settings/google-calendar/callback',
        ]);

        $url = app(GoogleCalendarGateway::class)->authorizationUrl('unpredictable-state');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $scopes = explode(' ', (string) ($query['scope'] ?? ''));

        $this->assertSame('unpredictable-state', $query['state']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame('consent', $query['prompt']);
        $this->assertSame('true', $query['include_granted_scopes']);
        $this->assertContains(GoogleCalendarApi::CALENDAR_EVENTS_OWNED, $scopes);
        $this->assertNotContains(GoogleCalendarApi::CALENDAR_EVENTS, $scopes);
        $this->assertContains(GoogleCalendarApi::CALENDAR_FREEBUSY, $scopes);
    }

    public function test_authorization_url_rejects_missing_oauth_configuration(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => null,
            'client_secret' => null,
            'redirect_uri' => null,
        ]);

        $this->expectException(RuntimeException::class);

        app(GoogleCalendarGateway::class)->authorizationUrl('state');
    }
}
