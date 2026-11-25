<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class CreateAction
{
    /**
     * @return array{
     *     certifications: Collection<int, Certification>,
     *     students: Collection<int, User>
     * }
     */
    public function __invoke(): array
    {
        $activeStudent = fn (Builder $query): Builder => $query
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value);

        $certifications = Certification::query()
            ->whereHas('enrollments', function (Builder $query) use ($activeStudent): void {
                $query
                    ->where('status', EnrollmentStatus::Learning->value)
                    ->whereHas('user', $activeStudent);
            })
            ->orderBy('name')
            ->get();

        $students = User::query()
            ->where($activeStudent)
            ->whereHas(
                'enrollments',
                fn (Builder $query): Builder => $query->where('status', EnrollmentStatus::Learning->value),
            )
            ->orderBy('name')
            ->orderBy('email')
            ->get();

        return compact('certifications', 'students');
    }
}
