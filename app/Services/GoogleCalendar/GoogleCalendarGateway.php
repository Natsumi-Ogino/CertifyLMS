<?php

declare(strict_types=1);

namespace App\Services\GoogleCalendar;

use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Services\Contracts\GoogleCalendarClientFactoryContract;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendarApi;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\FreeBusyRequest;
use Google\Service\Calendar\FreeBusyRequestItem;
use RuntimeException;
use Throwable;

final class GoogleCalendarGateway implements GoogleCalendarGatewayContract
{
    public function __construct(private readonly GoogleCalendarClientFactoryContract $clientFactory) {}

    public function authorizationUrl(string $state): string
    {
        $client = $this->newClient();
        $client->setState($state);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client->createAuthUrl();
    }

    public function exchangeAuthorizationCode(string $code): GoogleOAuthToken
    {
        $token = $this->fetchAuthorizationCodeToken($code);

        $expiresAt = isset($token['expires_in'])
            ? CarbonImmutable::now()->addSeconds((int) $token['expires_in'])
            : null;

        return new GoogleOAuthToken(
            accessToken: (string) $token['access_token'],
            refreshToken: isset($token['refresh_token']) ? (string) $token['refresh_token'] : null,
            expiresAt: $expiresAt,
        );
    }

    public function busyIntervals(
        GoogleCalendarCredential $credential,
        CarbonInterface $start,
        CarbonInterface $end,
    ): array {
        $calendar = new GoogleCalendarApi($this->authorizedClient($credential));
        $item = new FreeBusyRequestItem;
        $item->setId($credential->calendar_id);

        $request = new FreeBusyRequest;
        $request->setTimeMin($start->toRfc3339String());
        $request->setTimeMax($end->toRfc3339String());
        $request->setTimeZone((string) config('app.timezone'));
        $request->setItems([$item]);

        $response = $calendar->freebusy->query($request);
        $calendarResult = ($response->getCalendars() ?? [])[$credential->calendar_id] ?? null;
        if ($calendarResult === null || ! empty($calendarResult->getErrors())) {
            throw new RuntimeException('Googleカレンダーの空き状況を取得できませんでした。');
        }

        return array_map(
            fn ($period): array => [
                'start' => CarbonImmutable::parse($period->getStart())->setTimezone(config('app.timezone')),
                'end' => CarbonImmutable::parse($period->getEnd())->setTimezone(config('app.timezone')),
            ],
            $calendarResult->getBusy() ?? [],
        );
    }

    public function createMeetingEvent(GoogleCalendarCredential $credential, Meeting $meeting): string
    {
        $start = $meeting->scheduled_at->copy();
        $end = $start->copy()->addHour();

        $event = new Event([
            'summary' => 'CertifyLMS 面談',
            'description' => $meeting->meeting_url_snapshot !== null
                ? '面談URL: '.$meeting->meeting_url_snapshot
                : null,
            'location' => $meeting->meeting_url_snapshot,
            'start' => [
                'dateTime' => $start->toRfc3339String(),
                'timeZone' => config('app.timezone'),
            ],
            'end' => [
                'dateTime' => $end->toRfc3339String(),
                'timeZone' => config('app.timezone'),
            ],
            'extendedProperties' => [
                'private' => ['certify_lms_meeting_id' => $meeting->id],
            ],
        ]);

        $created = (new GoogleCalendarApi($this->authorizedClient($credential)))
            ->events
            ->insert($credential->calendar_id, $event, ['sendUpdates' => 'none']);

        $eventId = $created->getId();
        if (! is_string($eventId) || $eventId === '') {
            throw new RuntimeException('GoogleカレンダーのイベントIDを取得できませんでした。');
        }

        return $eventId;
    }

    public function deleteMeetingEvent(GoogleCalendarCredential $credential, string $eventId): void
    {
        (new GoogleCalendarApi($this->authorizedClient($credential)))
            ->events
            ->delete($credential->calendar_id, $eventId, ['sendUpdates' => 'none']);
    }

    public function revoke(GoogleCalendarCredential $credential): void
    {
        if (! $this->newClient()->revokeToken($credential->refresh_token)) {
            throw new RuntimeException('Google OAuthトークンを失効できませんでした。');
        }
    }

    private function authorizedClient(GoogleCalendarCredential $credential): GoogleClient
    {
        $client = $this->newClient();
        $client->setAccessToken([
            'access_token' => $credential->access_token,
            'refresh_token' => $credential->refresh_token,
            'expires_in' => 3600,
            'created' => now()->timestamp,
        ]);

        if ($credential->token_expires_at === null || $credential->token_expires_at->lessThanOrEqualTo(now()->addMinute())) {
            $token = $this->refreshAccessToken($client, $credential->refresh_token);

            $credential->update([
                'access_token' => (string) $token['access_token'],
                'refresh_token' => (string) ($token['refresh_token'] ?? $credential->refresh_token),
                'token_expires_at' => isset($token['expires_in'])
                    ? now()->addSeconds((int) $token['expires_in'])
                    : null,
            ]);
        }

        return $client;
    }

    private function newClient(): GoogleClient
    {
        return $this->clientFactory->make();
    }

    /** @return array<string, mixed> */
    private function fetchAuthorizationCodeToken(string $code): array
    {
        try {
            $token = $this->newClient()->fetchAccessTokenWithAuthCode($code);
            $this->assertTokenResponse($token);

            return $token;
        } catch (Throwable $exception) {
            throw new RuntimeException('Google OAuthトークンを取得できませんでした。', 0, $exception);
        }
    }

    /** @return array<string, mixed> */
    private function refreshAccessToken(GoogleClient $client, string $refreshToken): array
    {
        try {
            $token = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            $this->assertTokenResponse($token);

            return $token;
        } catch (Throwable $exception) {
            throw new RuntimeException('Google OAuthトークンを取得できませんでした。', 0, $exception);
        }
    }

    /** @param array<string, mixed> $token */
    private function assertTokenResponse(array $token): void
    {
        if (isset($token['error']) || ! isset($token['access_token'])) {
            throw new RuntimeException('Google OAuthトークンを取得できませんでした。');
        }
    }
}
