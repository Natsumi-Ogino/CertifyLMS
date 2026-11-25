<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

final class AnnouncementSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('role', UserRole::Admin->value)->firstOrFail();
        $students = $this->eligibleStudents()->get();
        $certification = Certification::query()
            ->whereHas(
                'enrollments',
                fn (Builder $query): Builder => $query
                    ->where('status', EnrollmentStatus::Learning->value)
                    ->whereIn('user_id', $students->modelKeys()),
            )
            ->orderBy('created_at')
            ->firstOrFail();
        $certificationStudents = $this->eligibleStudents()
            ->whereHas(
                'enrollments',
                fn (Builder $query): Builder => $query
                    ->where('status', EnrollmentStatus::Learning->value)
                    ->where('certification_id', $certification->id),
            )
            ->get();
        $targetStudent = $students->firstOrFail();

        $this->seedAnnouncement(
            $admin,
            'システムメンテナンスのお知らせ',
            'システムメンテナンスの予定をお知らせします。',
            AnnouncementTargetType::AllStudents,
            $students,
        );
        $this->seedAnnouncement(
            $admin,
            $certification->name.' 教材更新のお知らせ',
            '対象資格の教材を更新しました。',
            AnnouncementTargetType::Certification,
            $certificationStudents,
            targetCertificationId: $certification->id,
        );
        $this->seedAnnouncement(
            $admin,
            '学習状況のご確認',
            '学習状況をご確認ください。',
            AnnouncementTargetType::User,
            collect([$targetStudent]),
            targetUserId: $targetStudent->id,
        );
    }

    /** @return Builder<User> */
    private function eligibleStudents(): Builder
    {
        return User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->whereHas(
                'enrollments',
                fn (Builder $query): Builder => $query->where('status', EnrollmentStatus::Learning->value),
            )
            ->orderBy('created_at');
    }

    /** @param Collection<int, User> $recipients */
    private function seedAnnouncement(
        User $admin,
        string $title,
        string $body,
        AnnouncementTargetType $targetType,
        Collection $recipients,
        ?string $targetCertificationId = null,
        ?string $targetUserId = null,
    ): void {
        $announcement = Announcement::query()->firstOrCreate(
            ['title' => $title],
            [
                'body' => $body,
                'target_type' => $targetType,
                'target_certification_id' => $targetCertificationId,
                'target_user_id' => $targetUserId,
                'dispatched_count' => $recipients->count(),
                'dispatched_at' => now(),
                'created_by_user_id' => $admin->id,
            ],
        );

        foreach ($recipients as $recipient) {
            if ($recipient->notifications()->where('data->title', $announcement->title)->exists()) {
                continue;
            }

            $recipient->notify(
                (new AdminAnnouncementNotification($announcement))->onlyVia(['database']),
            );
        }
    }
}
