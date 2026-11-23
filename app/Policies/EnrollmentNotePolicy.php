<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;

class EnrollmentNotePolicy
{
    public function __construct(private readonly EnrollmentPolicy $enrollmentPolicy) {}

    public function viewAny(User $user, Enrollment $enrollment): bool
    {
        return $this->canAccessEnrollment($user, $enrollment);
    }

    public function create(User $user, Enrollment $enrollment): bool
    {
        return $user->role === UserRole::Coach
            && $this->enrollmentPolicy->view($user, $enrollment);
    }

    public function view(User $user, EnrollmentNote $note): bool
    {
        return $this->canAccessEnrollment($user, $note->enrollment);
    }

    public function update(User $user, EnrollmentNote $note): bool
    {
        return $user->role === UserRole::Coach
            && $note->author_user_id === $user->id
            && $this->enrollmentPolicy->view($user, $note->enrollment);
    }

    public function delete(User $user, EnrollmentNote $note): bool
    {
        return $this->update($user, $note);
    }

    private function canAccessEnrollment(User $user, Enrollment $enrollment): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Coach], true)
            && $this->enrollmentPolicy->view($user, $enrollment);
    }
}
