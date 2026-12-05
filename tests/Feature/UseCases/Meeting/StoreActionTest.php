<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Enums\MeetingStatus;
use App\Exceptions\MeetingQuota\InsufficientMeetingQuotaException;
use App\Exceptions\Mentoring\MeetingNoAvailableCoachException;
use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use App\UseCases\Meeting\StoreAction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class StoreActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_meeting_consumes_quota_and_notifies_coach(): void
    {
        Mail::fake();
        [$student, $coach, $enrollment, $scheduledAt] = $this->buildReservableScenario();

        $meeting = app(StoreAction::class)($enrollment, [
            'scheduled_at' => $scheduledAt->toDateTimeString(),
            'topic' => 'Actionテスト相談',
        ]);

        $this->assertSame(MeetingStatus::Reserved, $meeting->status);
        $this->assertSame($student->id, $meeting->student_id);
        $this->assertSame($coach->id, $meeting->coach_id);
        $this->assertNotNull($meeting->meeting_quota_transaction_id);
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'user_id' => $student->id,
            'related_meeting_id' => $meeting->id,
            'amount' => -1,
        ]);
        $this->assertSame('meeting_reserved', $coach->notifications()->first()->data['notification_type']);
    }

    public function test_throws_when_quota_is_insufficient_without_creating_meeting(): void
    {
        [$student, , $enrollment, $scheduledAt] = $this->buildReservableScenario(maxMeetings: 0);

        try {
            app(StoreAction::class)($enrollment, [
                'scheduled_at' => $scheduledAt->toDateTimeString(),
                'topic' => '残数不足',
            ]);
            $this->fail('InsufficientMeetingQuotaException が送出されるはずです。');
        } catch (InsufficientMeetingQuotaException) {
            $this->assertDatabaseCount('meetings', 0);
            $this->assertDatabaseCount('meeting_quota_transactions', 0);
        }
    }

    public function test_converts_unique_constraint_violation_without_consuming_quota(): void
    {
        [$student, $coach, $enrollment, $scheduledAt] = $this->buildReservableScenario();
        Meeting::factory()->canceled()->forCoach($coach)->forStudent(User::factory()->student()->create())->create([
            'scheduled_at' => $scheduledAt,
        ]);

        try {
            app(StoreAction::class)($enrollment, [
                'scheduled_at' => $scheduledAt->toDateTimeString(),
                'topic' => '重複予約',
            ]);
            $this->fail('MeetingNoAvailableCoachException が送出されるはずです。');
        } catch (MeetingNoAvailableCoachException) {
            $this->assertDatabaseCount('meetings', 1);
            $this->assertDatabaseMissing('meeting_quota_transactions', [
                'user_id' => $student->id,
                'amount' => -1,
            ]);
        }
    }

    public function test_rolls_back_meeting_and_quota_when_database_notification_fails(): void
    {
        [$student, , $enrollment, $scheduledAt] = $this->buildReservableScenario();
        Event::listen(
            'eloquent.creating: '.DatabaseNotification::class,
            fn () => throw new RuntimeException('データベース通知保存失敗'),
        );

        try {
            app(StoreAction::class)($enrollment, [
                'scheduled_at' => $scheduledAt->toDateTimeString(),
                'topic' => '通知失敗時のロールバック確認',
            ]);
            $this->fail('RuntimeException が送出されるはずです。');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('meetings', 0);
            $this->assertDatabaseMissing('meeting_quota_transactions', [
                'user_id' => $student->id,
                'amount' => -1,
            ]);
        }
    }

    public function test_connected_coach_receives_google_event_after_reservation_commits(): void
    {
        [, $coach, $enrollment, $scheduledAt] = $this->buildReservableScenario();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('busyIntervals')->once()->andReturn([]);
        $gateway->shouldReceive('createMeetingEvent')
            ->once()
            ->with(
                Mockery::on(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential)),
                Mockery::type(Meeting::class),
            )
            ->andReturn('google-event-id');
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $meeting = app(StoreAction::class)($enrollment, [
            'scheduled_at' => $scheduledAt->toDateTimeString(),
            'topic' => 'Google連携テスト',
        ]);

        $this->assertSame('google-event-id', $meeting->fresh()->google_calendar_event_id);
    }

    public function test_google_event_failure_does_not_roll_back_reservation_or_quota(): void
    {
        [$student, $coach, $enrollment, $scheduledAt] = $this->buildReservableScenario();
        GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('busyIntervals')->once()->andReturn([]);
        $gateway->shouldReceive('createMeetingEvent')->once()->andThrow(new RuntimeException('failure'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $meeting = app(StoreAction::class)($enrollment, [
            'scheduled_at' => $scheduledAt->toDateTimeString(),
            'topic' => 'Google失敗時テスト',
        ]);

        $this->assertSame(MeetingStatus::Reserved, $meeting->fresh()->status);
        $this->assertNull($meeting->fresh()->google_calendar_event_id);
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'user_id' => $student->id,
            'related_meeting_id' => $meeting->id,
            'amount' => -1,
        ]);
    }

    /**
     * @return array{User, User, Enrollment, Carbon}
     */
    private function buildReservableScenario(int $maxMeetings = 3): array
    {
        $student = User::factory()->student()->inProgress()->create(['max_meetings' => $maxMeetings]);
        $coach = User::factory()->coach()->inProgress()->create([
            'meeting_url' => 'https://meet.example.com/coach-room',
        ]);
        $admin = User::factory()->admin()->create();
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '18:00:00')->create();
        $enrollment = Enrollment::factory()->for($student)->for($certification)->learning()->create();
        $scheduledAt = now()->startOfDay()->next(Carbon::MONDAY)->setTime(10, 0);

        return [$student, $coach, $enrollment, $scheduledAt];
    }
}
