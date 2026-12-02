<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Jobs\DispatchAnnouncementNotificationsJob;
use App\Models\Announcement;
use App\Models\User;

final class StoreAction
{
    /**
     * @param array{
     *     title: string,
     *     body: string,
     *     target_type: string,
     *     target_certification_id?: string|null,
     *     target_user_id?: string|null
     * } $validated
     */
    public function __invoke(User $admin, array $validated): Announcement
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

        DispatchAnnouncementNotificationsJob::dispatch($announcement);

        return $announcement;
    }
}
