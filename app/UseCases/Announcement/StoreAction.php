<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use App\Services\BusinessNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

final class StoreAction
{
    public function __construct(private readonly BusinessNotificationService $notificationService) {}

    /**
     * @param array{
     *     title: string,
     *     body: string,
     *     target_type: string,
     *     target_certification_id?: string|null,
     *     target_user_id?: string|null
     * } $validated
     */
    public function __invoke(User $admin, array $validated): AnnouncementDispatchResult
    {
        $targetType = AnnouncementTargetType::from($validated['target_type']);
        $announcement = Announcement::query()->create([
            'title' => $validated['title'],
            'body' => $validated['body'],
            'target_type' => $targetType,
            'target_certification_id' => $targetType === AnnouncementTargetType::Certification
                ? $validated['target_certification_id']
                : null,
            'target_user_id' => $targetType === AnnouncementTargetType::User
                ? $validated['target_user_id']
                : null,
            'dispatched_count' => 0,
            'dispatched_at' => now(),
            'created_by_user_id' => $admin->id,
        ]);

        $dispatchedCount = 0;
        $hasFailures = false;

        foreach ($this->recipients($announcement)->cursor() as $recipient) {
            try {
                $deliveryResult = $this->notificationService->send(
                    $recipient,
                    new AdminAnnouncementNotification($announcement),
                );

                if ($deliveryResult === null) {
                    $hasFailures = true;

                    continue;
                }

                $dispatchedCount++;
                $hasFailures = $hasFailures || ! $deliveryResult;
            } catch (Throwable $exception) {
                $hasFailures = true;
                Log::error('管理者お知らせの配信に失敗しました。', [
                    'announcement_id' => $announcement->id,
                    'recipient_id' => $recipient->id,
                    'exception' => $exception,
                ]);
            }
        }

        $announcement->update(['dispatched_count' => $dispatchedCount]);

        return new AnnouncementDispatchResult($announcement->fresh(), $hasFailures);
    }

    /** @return Builder<User> */
    private function recipients(Announcement $announcement): Builder
    {
        return User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->whereHas('enrollments', function (Builder $query) use ($announcement): void {
                $query->where('status', EnrollmentStatus::Learning->value);

                if ($announcement->target_type === AnnouncementTargetType::Certification) {
                    $query->where('certification_id', $announcement->target_certification_id);
                }
            })
            ->when(
                $announcement->target_type === AnnouncementTargetType::User,
                fn (Builder $query): Builder => $query->whereKey($announcement->target_user_id),
            )
            ->orderBy('id');
    }
}
