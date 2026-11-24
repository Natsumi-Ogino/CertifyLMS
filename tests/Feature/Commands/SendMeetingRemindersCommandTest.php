<?php

declare(strict_types=1);

namespace Tests\Feature\Commands;

use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingReminderDelivery;
use App\Models\User;
use App\Notifications\MeetingReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendMeetingRemindersCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-23 09:00:00');
        Mail::fake();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_eve_sends_individual_notifications_to_active_student_and_coach(): void
    {
        [$meeting, $student, $coach] = $this->createMeeting('2026-11-24 15:00:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('面談リマインダーを 2 件送信しました。')
            ->assertExitCode(0);

        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(1, $coach->notifications()->count());
        $this->assertSame(
            'meeting_reminder_eve',
            $student->notifications()->first()->data['notification_type'],
        );
        $this->assertSame(
            route('meetings.show', $meeting),
            $student->notifications()->first()->data['url'],
        );
        $this->assertDatabaseCount('meeting_reminder_deliveries', 2);
    }

    public function test_reminder_uses_database_and_mail_channels(): void
    {
        Notification::fake();
        [, $student, $coach] = $this->createMeeting('2026-11-24 15:00:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->assertExitCode(0);

        foreach ([$student, $coach] as $recipient) {
            Notification::assertSentTo(
                $recipient,
                MeetingReminderNotification::class,
                fn ($notification, array $channels): bool => $channels === ['database'],
            );
            Notification::assertSentTo(
                $recipient,
                MeetingReminderNotification::class,
                fn ($notification, array $channels): bool => $channels === ['mail'],
            );
        }
    }

    public function test_one_hour_before_sends_only_upcoming_meetings_within_one_hour_window(): void
    {
        [$target, $student, $coach] = $this->createMeeting('2026-11-23 10:00:30');
        $this->createMeeting('2026-11-23 10:01:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])
            ->expectsOutput('面談リマインダーを 2 件送信しました。')
            ->assertExitCode(0);

        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(1, $coach->notifications()->count());
        $this->assertDatabaseHas('meeting_reminder_deliveries', [
            'meeting_id' => $target->id,
            'window' => MeetingReminderWindow::OneHourBefore->value,
        ]);
    }

    public function test_unsent_one_hour_reminder_is_sent_on_next_scheduled_execution(): void
    {
        [, $student, $coach] = $this->createMeeting('2026-11-23 10:00:00');
        CarbonImmutable::setTestNow('2026-11-23 09:01:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])
            ->expectsOutput('面談リマインダーを 2 件送信しました。')
            ->assertExitCode(0);

        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(1, $coach->notifications()->count());
    }

    public function test_canceled_completed_and_out_of_range_meetings_are_excluded(): void
    {
        $this->createMeeting('2026-11-24 15:00:00', MeetingStatus::Canceled);
        $this->createMeeting('2026-11-24 16:00:00', MeetingStatus::Completed);
        $this->createMeeting('2026-11-25 15:00:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('面談リマインダーを 0 件送信しました。')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('meeting_reminder_deliveries', 0);
    }

    public function test_only_active_parties_receive_reminders(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $this->createMeeting('2026-11-24 15:00:00', MeetingStatus::Reserved, $student, $coach);

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('面談リマインダーを 1 件送信しました。')
            ->assertExitCode(0);

        $this->assertSame(0, $student->notifications()->count());
        $this->assertSame(1, $coach->notifications()->count());
        $this->assertDatabaseCount('meeting_reminder_deliveries', 1);
    }

    public function test_repeated_execution_and_rescheduling_do_not_duplicate_same_window(): void
    {
        [$meeting, $student, $coach] = $this->createMeeting('2026-11-24 15:00:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])->assertExitCode(0);
        $meeting->update(['scheduled_at' => '2026-11-24 18:00:00']);
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutput('面談リマインダーを 0 件送信しました。')
            ->assertExitCode(0);

        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(1, $coach->notifications()->count());
        $this->assertDatabaseCount('meeting_reminder_deliveries', 2);
    }

    public function test_eve_and_one_hour_before_are_sent_once_each(): void
    {
        [$meeting, $student, $coach] = $this->createMeeting('2026-11-24 10:00:00');

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])->assertExitCode(0);
        CarbonImmutable::setTestNow('2026-11-24 09:00:00');
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])->assertExitCode(0);

        $this->assertSame(2, $student->notifications()->count());
        $this->assertSame(2, $coach->notifications()->count());
        $this->assertDatabaseCount('meeting_reminder_deliveries', 4);
        $this->assertSame(4, MeetingReminderDelivery::query()->where('meeting_id', $meeting->id)->whereNotNull('sent_at')->count());
    }

    public function test_invalid_window_is_rejected(): void
    {
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'invalid'])
            ->expectsOutput('--window には eve または one_hour_before を指定してください。')
            ->assertExitCode(2);
    }

    public function test_schedule_registers_both_reminder_windows(): void
    {
        $events = collect(app(Schedule::class)->events());
        $eve = $events->first(fn ($event): bool => str_contains($event->command ?? '', '--window=eve'));
        $oneHour = $events->first(fn ($event): bool => str_contains($event->command ?? '', '--window=one_hour_before'));

        $this->assertNotNull($eve);
        $this->assertSame('0 9 * * *', $eve->expression);
        $this->assertSame(config('app.timezone'), $eve->timezone);
        $this->assertNotNull($oneHour);
        $this->assertSame('* * * * *', $oneHour->expression);
        $this->assertSame(config('app.timezone'), $oneHour->timezone);
    }

    /** @return array{Meeting, User, User} */
    private function createMeeting(
        string $scheduledAt,
        MeetingStatus $status = MeetingStatus::Reserved,
        ?User $student = null,
        ?User $coach = null,
    ): array {
        $student ??= User::factory()->student()->inProgress()->create();
        $coach ??= User::factory()->coach()->inProgress()->create();
        $meeting = Meeting::factory()
            ->forStudent($student)
            ->forCoach($coach)
            ->create([
                'scheduled_at' => $scheduledAt,
                'status' => $status->value,
            ]);

        return [$meeting, $student, $coach];
    }
}
