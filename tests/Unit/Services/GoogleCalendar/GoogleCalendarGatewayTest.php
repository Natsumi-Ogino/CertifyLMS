<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GoogleCalendar;

use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Services\Contracts\GoogleCalendarClientFactoryContract;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use Carbon\CarbonImmutable;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendarApi;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use OutOfBoundsException;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Tests\TestCase;

#[Group('external-api')]
class GoogleCalendarGatewayTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_unmocked_google_http_request_is_blocked(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'redirect_uri' => 'http://localhost/settings/google-calendar/callback',
        ]);

        try {
            app(GoogleCalendarGateway::class)->exchangeAuthorizationCode('authorization-code');
            $this->fail('未モックのGoogle HTTP通信が遮断されませんでした。');
        } catch (RuntimeException $exception) {
            $this->assertInstanceOf(OutOfBoundsException::class, $exception->getPrevious());
        }
    }

    public function test_exchange_authorization_code_returns_token_without_real_http_request(): void
    {
        $gateway = $this->gatewayWithResponses([
            $this->jsonResponse([
                'access_token' => 'access-token',
                'refresh_token' => 'refresh-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
        ], $history);

        $token = $gateway->exchangeAuthorizationCode('authorization-code');

        $this->assertSame('access-token', $token->accessToken);
        $this->assertSame('refresh-token', $token->refreshToken);
        $this->assertNotNull($token->expiresAt);
        $this->assertCount(1, $history);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('oauth2.googleapis.com', $history[0]['request']->getUri()->getHost());
        $this->assertStringContainsString('code=authorization-code', (string) $history[0]['request']->getBody());
    }

    public function test_busy_intervals_are_mapped_without_real_http_request(): void
    {
        $credential = GoogleCalendarCredential::factory()->create();
        $gateway = $this->gatewayWithResponses([
            $this->jsonResponse([
                'calendars' => [
                    'primary' => [
                        'busy' => [[
                            'start' => '2026-12-10T01:00:00Z',
                            'end' => '2026-12-10T02:00:00Z',
                        ]],
                    ],
                ],
            ]),
        ], $history);

        $intervals = $gateway->busyIntervals(
            $credential,
            CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Tokyo'),
            CarbonImmutable::parse('2026-12-10 18:00:00', 'Asia/Tokyo'),
        );

        $this->assertCount(1, $intervals);
        $this->assertSame('2026-12-10 10:00:00', $intervals[0]['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 11:00:00', $intervals[0]['end']->format('Y-m-d H:i:s'));
        $this->assertCount(1, $history);
        $this->assertSame('/calendar/v3/freeBusy', $history[0]['request']->getUri()->getPath());
    }

    public function test_meeting_event_is_created_without_real_http_request(): void
    {
        $credential = GoogleCalendarCredential::factory()->create();
        $meeting = Meeting::factory()->reserved()->create([
            'scheduled_at' => '2026-12-10 10:00:00',
            'meeting_url_snapshot' => 'https://meet.example.com/test',
        ]);
        $gateway = $this->gatewayWithResponses([
            $this->jsonResponse(['id' => 'google-event-id']),
        ], $history);

        $eventId = $gateway->createMeetingEvent($credential, $meeting);

        $this->assertSame('google-event-id', $eventId);
        $this->assertCount(1, $history);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/calendar/v3/calendars/primary/events', $history[0]['request']->getUri()->getPath());
        $payload = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('CertifyLMS 面談', $payload['summary']);
        $this->assertSame($meeting->id, $payload['extendedProperties']['private']['certify_lms_meeting_id']);
    }

    public function test_meeting_event_is_deleted_without_real_http_request(): void
    {
        $credential = GoogleCalendarCredential::factory()->create();
        $gateway = $this->gatewayWithResponses([
            new Response(204),
        ], $history);

        $gateway->deleteMeetingEvent($credential, 'google-event-id');

        $this->assertCount(1, $history);
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame(
            '/calendar/v3/calendars/primary/events/google-event-id',
            $history[0]['request']->getUri()->getPath(),
        );
    }

    public function test_expired_token_is_refreshed_before_calendar_request(): void
    {
        $credential = GoogleCalendarCredential::factory()->create([
            'access_token' => 'expired-access-token',
            'refresh_token' => 'refresh-token',
            'token_expires_at' => now()->subMinute(),
        ]);
        $gateway = $this->gatewayWithResponses([
            $this->jsonResponse([
                'access_token' => 'refreshed-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            $this->jsonResponse([
                'calendars' => ['primary' => ['busy' => []]],
            ]),
        ], $history);

        $intervals = $gateway->busyIntervals(
            $credential,
            CarbonImmutable::now(),
            CarbonImmutable::now()->addDay(),
        );

        $this->assertSame([], $intervals);
        $this->assertCount(2, $history);
        $this->assertSame('oauth2.googleapis.com', $history[0]['request']->getUri()->getHost());
        $this->assertSame('/calendar/v3/freeBusy', $history[1]['request']->getUri()->getPath());
        $this->assertSame('refreshed-access-token', $credential->fresh()->access_token);
        $this->assertSame('refresh-token', $credential->fresh()->refresh_token);
        $this->assertTrue($credential->fresh()->token_expires_at->isFuture());
    }

    public function test_refresh_failure_stops_before_calendar_request_and_preserves_credential(): void
    {
        $credential = GoogleCalendarCredential::factory()->create([
            'access_token' => 'expired-access-token',
            'refresh_token' => 'refresh-token',
            'token_expires_at' => now()->subMinute(),
        ]);
        $gateway = $this->gatewayWithResponses([
            $this->jsonResponse([
                'error' => 'invalid_grant',
                'error_description' => 'Token has been expired or revoked.',
            ], 400),
        ], $history);

        try {
            $gateway->busyIntervals(
                $credential,
                CarbonImmutable::now(),
                CarbonImmutable::now()->addDay(),
            );
            $this->fail('トークン更新失敗時に例外が送出されませんでした。');
        } catch (RuntimeException $exception) {
            $this->assertSame('Google OAuthトークンを取得できませんでした。', $exception->getMessage());
        }

        $this->assertCount(1, $history);
        $this->assertSame('expired-access-token', $credential->fresh()->access_token);
        $this->assertSame('refresh-token', $credential->fresh()->refresh_token);
    }

    public function test_revoke_uses_mocked_oauth_endpoint(): void
    {
        $credential = GoogleCalendarCredential::factory()->create();
        $gateway = $this->gatewayWithResponses([
            new Response(200),
        ], $history);

        $gateway->revoke($credential);

        $this->assertCount(1, $history);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('oauth2.googleapis.com', $history[0]['request']->getUri()->getHost());
        $this->assertSame('/revoke', $history[0]['request']->getUri()->getPath());
    }

    /**
     * @param list<Response> $responses
     * @param array<int, array{request: RequestInterface, response: ?ResponseInterface, error: ?\Throwable, options: array<string, mixed>}> $history
     */
    private function gatewayWithResponses(array $responses, ?array &$history): GoogleCalendarGateway
    {
        $mockHandler = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mockHandler);
        $history = [];
        $handlerStack->push(Middleware::history($history));

        $client = new GoogleClient;
        $client->setApplicationName('CertifyLMS Test');
        $client->setClientId('test-client-id');
        $client->setClientSecret('test-client-secret');
        $client->setRedirectUri('http://localhost/settings/google-calendar/callback');
        $client->addScope([
            GoogleCalendarApi::CALENDAR_EVENTS_OWNED,
            GoogleCalendarApi::CALENDAR_FREEBUSY,
        ]);
        $client->setHttpClient(new GuzzleClient(['handler' => $handlerStack]));

        $factory = Mockery::mock(GoogleCalendarClientFactoryContract::class);
        $factory->shouldReceive('make')->once()->andReturn($client);

        return new GoogleCalendarGateway($factory);
    }

    /** @param array<string, mixed> $payload */
    private function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }
}
