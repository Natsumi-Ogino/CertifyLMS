<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class GoogleCalendarService
{
    public function __construct(private readonly GoogleCalendarGatewayContract $gateway) {}

    public function authorizationUrl(string $state): string
    {
        return $this->gateway->authorizationUrl($state);
    }

    public function connect(User $coach, string $code): GoogleCalendarCredential
    {
        $token = $this->gateway->exchangeAuthorizationCode($code);
        $existing = $coach->googleCredential;
        $refreshToken = $token->refreshToken ?? $existing?->refresh_token;

        if ($refreshToken === null || $refreshToken === '') {
            throw new RuntimeException('Google OAuthのrefresh tokenを取得できませんでした。');
        }

        $credential = GoogleCalendarCredential::query()->updateOrCreate(
            ['user_id' => $coach->id],
            [
                'access_token' => $token->accessToken,
                'refresh_token' => $refreshToken,
                'token_expires_at' => $token->expiresAt,
                'calendar_id' => 'primary',
                'connected_at' => now(),
            ],
        );

        $coach->setRelation('googleCredential', $credential);

        return $credential;
    }

    public function disconnect(User $coach): void
    {
        $credential = $coach->googleCredential;
        if ($credential === null) {
            return;
        }

        try {
            $this->gateway->revoke($credential);
        } catch (Throwable $exception) {
            $this->logFailure('revoke', $coach, $exception);
        } finally {
            $credential->delete();
            $coach->unsetRelation('googleCredential');
        }
    }

    /** @return array<int, array{start: CarbonInterface, end: CarbonInterface}> */
    public function busyIntervalsFor(User $coach, CarbonInterface $start, CarbonInterface $end): array
    {
        $credential = $coach->googleCredential;
        if ($credential === null) {
            return [];
        }

        try {
            return $this->gateway->busyIntervals($credential, $start, $end);
        } catch (Throwable $exception) {
            $this->logFailure('freebusy', $coach, $exception);

            return [];
        }
    }

    public function syncCreatedMeeting(Meeting $meeting): void
    {
        $meeting->loadMissing('coach.googleCredential');
        $credential = $meeting->coach?->googleCredential;
        if ($credential === null || $meeting->google_calendar_event_id !== null) {
            return;
        }

        try {
            $eventId = $this->gateway->createMeetingEvent($credential, $meeting);
            $meeting->update(['google_calendar_event_id' => $eventId]);
        } catch (Throwable $exception) {
            $this->logFailure('create_event', $meeting->coach, $exception, $meeting);
        }
    }

    public function syncCanceledMeeting(Meeting $meeting): void
    {
        if ($meeting->google_calendar_event_id === null) {
            return;
        }

        $meeting->loadMissing('coach.googleCredential');
        $credential = $meeting->coach?->googleCredential;
        if ($credential === null) {
            return;
        }

        try {
            $this->gateway->deleteMeetingEvent($credential, $meeting->google_calendar_event_id);
        } catch (Throwable $exception) {
            $this->logFailure('delete_event', $meeting->coach, $exception, $meeting);
        }
    }

    private function logFailure(
        string $operation,
        User $coach,
        Throwable $exception,
        ?Meeting $meeting = null,
    ): void {
        Log::warning('Googleカレンダー連携処理に失敗しました。', [
            'operation' => $operation,
            'coach_id' => $coach->id,
            'meeting_id' => $meeting?->id,
            'exception_class' => $exception::class,
        ]);
    }
}
