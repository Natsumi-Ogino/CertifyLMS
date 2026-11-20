<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;

class EnrollmentGoalPolicy
{
    public function __construct(private readonly EnrollmentPolicy $enrollmentPolicy) {}

    public function view(User $user, EnrollmentGoal $goal): bool
    {
        return $this->enrollmentPolicy->view($user, $goal->enrollment);
    }

    public function create(User $user, Enrollment $enrollment): bool
    {
        return $this->canManage($user, $enrollment);
    }

    public function update(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManage($user, $goal->enrollment);
    }

    public function delete(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManage($user, $goal->enrollment);
    }

    public function markAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManage($user, $goal->enrollment) && ! $goal->isAchieved();
    }

    public function unmarkAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->canManage($user, $goal->enrollment) && $goal->isAchieved();
    }

    private function canManage(User $user, Enrollment $enrollment): bool
    {
        return $user->role === UserRole::Student
            && $user->status === UserStatus::InProgress
            && $enrollment->user_id === $user->id
            && $enrollment->status === EnrollmentStatus::Learning
            && ! $enrollment->trashed();
    }
}
