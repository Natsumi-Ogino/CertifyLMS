<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Enums\MeetingStatus;
use App\Exceptions\MeetingQuota\InsufficientMeetingQuotaException;
use App\Exceptions\Mentoring\MeetingNoAvailableCoachException;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Notifications\MeetingReservedNotification;
use App\Services\BusinessNotificationService;
use App\Services\CoachMeetingLoadService;
use App\Services\GoogleCalendarService;
use App\Services\MeetingAvailabilityService;
use App\Services\MeetingQuotaService;
use App\UseCases\MeetingQuota\ConsumeQuotaAction;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class StoreAction
{
    public function __construct(
        private readonly MeetingAvailabilityService $availability,
        private readonly CoachMeetingLoadService $coachLoad,
        private readonly MeetingQuotaService $quota,
        private readonly ConsumeQuotaAction $consumeQuota,
        private readonly BusinessNotificationService $notifications,
        private readonly GoogleCalendarService $googleCalendar,
    ) {}

    /**
     * @param array{scheduled_at: string, topic: string} $validated
     */
    public function __invoke(Enrollment $enrollment, array $validated): Meeting
    {
        $scheduledAt = Carbon::parse($validated['scheduled_at']);
        $student = $enrollment->user;

        if ($this->quota->remaining($student) < 1) {
            throw new InsufficientMeetingQuotaException;
        }

        // 外部 API 呼び出しを DB トランザクション外で完了させ、ロック保持時間を延ばさない。
        $candidates = $this->availability->validateSlot($enrollment->certification, $scheduledAt);

        $meeting = DB::transaction(function () use ($enrollment, $student, $scheduledAt, $validated, $candidates) {
            // 候補取得後に残数が変わる競合へ備えて、更新直前にも再確認する。
            if ($this->quota->remaining($student) < 1) {
                throw new InsufficientMeetingQuotaException;
            }

            $coach = $this->coachLoad->leastLoadedCoach($candidates);

            try {
                $meeting = Meeting::create([
                    'enrollment_id' => $enrollment->id,
                    'coach_id' => $coach->id,
                    'student_id' => $student->id,
                    'scheduled_at' => $scheduledAt,
                    'status' => MeetingStatus::Reserved->value,
                    'topic' => $validated['topic'],
                    'meeting_url_snapshot' => $coach->meeting_url,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                throw new MeetingNoAvailableCoachException($exception);
            }

            $transaction = ($this->consumeQuota)($student, $meeting->id);
            $meeting->update(['meeting_quota_transaction_id' => $transaction->id]);
            $meeting = $meeting->fresh();

            $this->notifications->send($meeting->coach, new MeetingReservedNotification($meeting));

            return $meeting;
        });

        $this->googleCalendar->syncCreatedMeeting($meeting);

        return $meeting;
    }
}
