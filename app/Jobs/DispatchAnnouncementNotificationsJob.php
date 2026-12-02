<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use App\Services\BusinessNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DispatchAnnouncementNotificationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly Announcement $announcement)
    {
        $this->afterCommit();
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(BusinessNotificationService $notificationService): void
    {
        $dispatchedCount = 0;

        $this->recipients()->chunkById(100, function ($recipients) use ($notificationService, &$dispatchedCount): void {
            foreach ($recipients as $recipient) {
                try {
                    $result = $notificationService->send(
                        $recipient,
                        new AdminAnnouncementNotification($this->announcement),
                    );

                    if ($result !== null) {
                        $dispatchedCount++;
                    }
                } catch (Throwable $exception) {
                    Log::error('管理者お知らせの配信登録に失敗しました。', [
                        'announcement_id' => $this->announcement->id,
                        'recipient_id' => $recipient->id,
                        'exception' => $exception,
                    ]);
                }
            }
        });

        $this->announcement->update(['dispatched_count' => $dispatchedCount]);
    }

    /** @return Builder<User> */
    private function recipients(): Builder
    {
        return User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->whereHas('enrollments', function (Builder $query): void {
                $query->where('status', EnrollmentStatus::Learning->value);

                if ($this->announcement->target_type === AnnouncementTargetType::Certification) {
                    $query->where('certification_id', $this->announcement->target_certification_id);
                }
            })
            ->when(
                $this->announcement->target_type === AnnouncementTargetType::User,
                fn (Builder $query): Builder => $query->whereKey($this->announcement->target_user_id),
            )
            ->orderBy('id');
    }
}
