<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\MeetingStatus;
use App\Exceptions\Mentoring\MeetingAlreadyStartedException;
use App\Exceptions\Mentoring\MeetingStatusTransitionException;
use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Models\MeetingQuotaTransaction;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use App\UseCases\Meeting\CancelAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CancelActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancels_meeting_refunds_student_and_notifies_other_party(): void
    {
        Mail::fake();
        $student = User::factory()->student()->inProgress()->create(['max_meetings' => 5]);
        $coach = User::factory()->coach()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
        ]);

        $result = app(CancelAction::class)($meeting, $student);

        $this->assertSame(MeetingStatus::Canceled, $result->status);
        $this->assertSame($student->id, $result->canceled_by_user_id);
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'user_id' => $student->id,
            'related_meeting_id' => $meeting->id,
            'type' => MeetingQuotaTransactionType::Refunded->value,
            'amount' => 1,
        ]);
        $this->assertSame('meeting_canceled', $coach->notifications()->first()->data['notification_type']);
    }

    public function test_rejects_second_cancellation_without_second_refund(): void
    {
        Mail::fake();
        $student = User::factory()->student()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
        ]);
        $action = app(CancelAction::class);
        $action($meeting, $student);

        try {
            $action($meeting, $student);
            $this->fail('MeetingStatusTransitionException が送出されるはずです。');
        } catch (MeetingStatusTransitionException) {
            $this->assertSame(1, MeetingQuotaTransaction::query()
                ->where('related_meeting_id', $meeting->id)
                ->where('type', MeetingQuotaTransactionType::Refunded->value)
                ->count());
        }
    }

    public function test_rejects_cancellation_after_meeting_start(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forStudent($student)->create([
            'scheduled_at' => now()->subMinute(),
        ]);

        try {
            app(CancelAction::class)($meeting, $student);
            $this->fail('MeetingAlreadyStartedException が送出されるはずです。');
        } catch (MeetingAlreadyStartedException) {
            $this->assertSame(MeetingStatus::Reserved, $meeting->fresh()->status);
            $this->assertDatabaseMissing('meeting_quota_transactions', [
                'related_meeting_id' => $meeting->id,
                'type' => MeetingQuotaTransactionType::Refunded->value,
            ]);
        }
    }

    public function test_rolls_back_cancellation_and_refund_when_database_notification_fails(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
        ]);
        Event::listen(
            'eloquent.creating: '.DatabaseNotification::class,
            fn () => throw new RuntimeException('データベース通知保存失敗'),
        );

        try {
            app(CancelAction::class)($meeting, $student);
            $this->fail('RuntimeException が送出されるはずです。');
        } catch (RuntimeException) {
            $this->assertSame(MeetingStatus::Reserved, $meeting->fresh()->status);
            $this->assertDatabaseMissing('meeting_quota_transactions', [
                'related_meeting_id' => $meeting->id,
                'type' => MeetingQuotaTransactionType::Refunded->value,
            ]);
        }
    }

    public function test_cancel_deletes_google_event_after_database_commit(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
            'google_calendar_event_id' => 'google-event-id',
        ]);
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('deleteMeetingEvent')
            ->once()
            ->with(
                Mockery::on(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential)),
                'google-event-id',
            );
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $result = app(CancelAction::class)($meeting, $student);

        $this->assertSame(MeetingStatus::Canceled, $result->status);
    }

    public function test_google_delete_failure_does_not_roll_back_cancellation_or_refund(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
            'google_calendar_event_id' => 'google-event-id',
        ]);
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('deleteMeetingEvent')->once()->andThrow(new RuntimeException('failure'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $result = app(CancelAction::class)($meeting, $student);

        $this->assertSame(MeetingStatus::Canceled, $result->status);
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'user_id' => $student->id,
            'related_meeting_id' => $meeting->id,
            'type' => MeetingQuotaTransactionType::Refunded->value,
            'amount' => 1,
        ]);
    }
}
