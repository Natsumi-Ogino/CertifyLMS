<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\MeetingStatus;
use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use App\Services\GoogleCalendar\GoogleOAuthToken;
use App\Services\GoogleCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\TestCase;

#[Group('external-api')]
class GoogleCalendarServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_connect_persists_tokens_for_the_coach(): void
    {
        $coach = User::factory()->coach()->create();
        $expiresAt = CarbonImmutable::now()->addHour();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('exchangeAuthorizationCode')
            ->once()
            ->with('authorization-code')
            ->andReturn(new GoogleOAuthToken('access-token', 'refresh-token', $expiresAt));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $credential = app(GoogleCalendarService::class)->connect($coach, 'authorization-code');

        $this->assertSame($coach->id, $credential->user_id);
        $this->assertSame('primary', $credential->calendar_id);
        $this->assertSame('access-token', $credential->access_token);
        $this->assertSame('refresh-token', $credential->refresh_token);
        $this->assertSame($expiresAt->timestamp, $credential->token_expires_at?->timestamp);
        $this->assertArrayNotHasKey('access_token', $credential->toArray());
        $this->assertArrayNotHasKey('refresh_token', $credential->toArray());
    }

    public function test_reconnect_preserves_existing_refresh_token_when_google_omits_it(): void
    {
        $coach = User::factory()->coach()->create();
        GoogleCalendarCredential::factory()->forCoach($coach)->create([
            'refresh_token' => 'existing-refresh-token',
        ]);
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('exchangeAuthorizationCode')
            ->once()
            ->andReturn(new GoogleOAuthToken('new-access-token', null, CarbonImmutable::now()->addHour()));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $credential = app(GoogleCalendarService::class)->connect($coach, 'authorization-code');

        $this->assertSame('new-access-token', $credential->access_token);
        $this->assertSame('existing-refresh-token', $credential->refresh_token);
        $this->assertDatabaseCount('google_calendar_credentials', 1);
    }

    public function test_disconnect_deletes_local_credential_even_when_google_revoke_fails(): void
    {
        $coach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('revoke')->once()->with(Mockery::on(
            fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential),
        ))->andThrow(new RuntimeException('failure'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        app(GoogleCalendarService::class)->disconnect($coach);

        $this->assertDatabaseMissing('google_calendar_credentials', ['id' => $credential->id]);
    }

    public function test_busy_intervals_fall_back_to_empty_when_google_fails(): void
    {
        $coach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('busyIntervals')->once()->with(
            Mockery::on(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential)),
            Mockery::type(CarbonImmutable::class),
            Mockery::type(CarbonImmutable::class),
        )
            ->andThrow(new RuntimeException('failure'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $result = app(GoogleCalendarService::class)->busyIntervalsFor(
            $coach,
            CarbonImmutable::parse('2026-06-01 00:00:00'),
            CarbonImmutable::parse('2026-06-02 00:00:00'),
        );

        $this->assertSame([], $result);
    }

    public function test_created_meeting_is_linked_to_google_event(): void
    {
        $coach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('createMeetingEvent')->once()->with(
            Mockery::on(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential)),
            Mockery::on(fn (Meeting $candidate): bool => $candidate->is($meeting)),
        )->andReturn('google-event-id');
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        app(GoogleCalendarService::class)->syncCreatedMeeting($meeting);

        $this->assertSame('google-event-id', $meeting->fresh()->google_calendar_event_id);
    }

    public function test_google_create_failure_does_not_change_meeting(): void
    {
        $coach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('createMeetingEvent')->once()->with(
            Mockery::on(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential)),
            Mockery::type(Meeting::class),
        )
            ->andThrow(new RuntimeException('failure'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        app(GoogleCalendarService::class)->syncCreatedMeeting($meeting);

        $this->assertNull($meeting->fresh()->google_calendar_event_id);
    }

    public function test_canceled_meeting_deletes_linked_google_event(): void
    {
        $coach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $meeting = Meeting::factory()->canceled()->forCoach($coach)->create([
            'google_calendar_event_id' => 'google-event-id',
        ]);
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('deleteMeetingEvent')->once()->with(
            Mockery::on(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential)),
            'google-event-id',
        );
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        app(GoogleCalendarService::class)->syncCanceledMeeting($meeting);

        $this->addToAssertionCount(1);
    }

    public function test_deleted_google_event_does_not_break_local_cancellation(): void
    {
        $coach = User::factory()->coach()->create();
        GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $meeting = Meeting::factory()->canceled()->forCoach($coach)->create([
            'google_calendar_event_id' => 'deleted-google-event-id',
        ]);
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('deleteMeetingEvent')
            ->once()
            ->andThrow(new RuntimeException('Google Calendar returned 410 Gone.'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        app(GoogleCalendarService::class)->syncCanceledMeeting($meeting);

        $this->assertSame(MeetingStatus::Canceled, $meeting->fresh()->status);
    }
}
