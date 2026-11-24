<?php

declare(strict_types=1);

namespace App\Console\Commands\Mentoring;

use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingReminderDelivery;
use App\Models\User;
use App\Notifications\MeetingReminderNotification;
use App\Services\BusinessNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendMeetingRemindersCommand extends Command
{
    protected $signature = 'notifications:send-meeting-reminders
        {--window= : 配信タイミング (eve / one_hour_before)}';

    protected $description = '予約済み面談の前日・1時間前リマインダーを当事者へ送信する';

    public function handle(BusinessNotificationService $notifications): int
    {
        $window = MeetingReminderWindow::tryFrom((string) $this->option('window'));
        if ($window === null) {
            $this->error('--window には eve または one_hour_before を指定してください。');

            return self::INVALID;
        }

        [$from, $until] = $this->targetRange($window);
        $sentCount = 0;

        Meeting::query()
            ->where('status', MeetingStatus::Reserved->value)
            ->where('scheduled_at', '>=', $from)
            ->where('scheduled_at', '<', $until)
            ->with(['student', 'coach'])
            ->chunkById(100, function ($meetings) use ($notifications, $window, &$sentCount): void {
                foreach ($meetings as $meeting) {
                    foreach ([$meeting->student, $meeting->coach] as $recipient) {
                        if (! $recipient instanceof User || ! $notifications->canReceive($recipient)) {
                            continue;
                        }

                        try {
                            DB::transaction(function () use ($meeting, $recipient, $window, $notifications, &$sentCount): void {
                                $claimed = MeetingReminderDelivery::query()->insertOrIgnore([
                                    'id' => (string) str()->ulid(),
                                    'meeting_id' => $meeting->id,
                                    'recipient_user_id' => $recipient->id,
                                    'window' => $window->value,
                                    'sent_at' => null,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);

                                if ($claimed !== 1) {
                                    return;
                                }

                                $notifications->send(
                                    $recipient,
                                    new MeetingReminderNotification($meeting, $window),
                                );

                                MeetingReminderDelivery::query()
                                    ->where('meeting_id', $meeting->id)
                                    ->where('recipient_user_id', $recipient->id)
                                    ->where('window', $window->value)
                                    ->update(['sent_at' => now(), 'updated_at' => now()]);
                                $sentCount++;
                            });
                        } catch (Throwable $exception) {
                            report($exception);
                        }
                    }
                }
            });

        $this->info("面談リマインダーを {$sentCount} 件送信しました。");

        return self::SUCCESS;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function targetRange(MeetingReminderWindow $window): array
    {
        $now = CarbonImmutable::now();

        return match ($window) {
            MeetingReminderWindow::Eve => [
                $now->addDay()->startOfDay(),
                $now->addDays(2)->startOfDay(),
            ],
            MeetingReminderWindow::OneHourBefore => [
                $now->startOfMinute(),
                $now->addHour()->startOfMinute()->addMinute(),
            ],
        };
    }
}
