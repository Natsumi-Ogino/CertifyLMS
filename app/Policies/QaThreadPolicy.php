<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;

class QaThreadPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, UserRole::cases(), true);
    }

    public function view(User $user, QaThread $thread): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        $thread->loadMissing('certification');

        return in_array($user->role, [UserRole::Student, UserRole::Coach], true)
            && $thread->certification->status === CertificationStatus::Published;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Student;
    }

    public function update(User $user, QaThread $thread): bool
    {
        return $user->role === UserRole::Student && $thread->user_id === $user->id;
    }

    public function delete(User $user, QaThread $thread): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        return $user->role === UserRole::Student
            && $thread->user_id === $user->id
            && ! $thread->replies()->exists();
    }

    public function resolve(User $user, QaThread $thread): bool
    {
        if ($user->role === UserRole::Student) {
            return $thread->user_id === $user->id;
        }

        if ($user->role !== UserRole::Coach) {
            return false;
        }

        return $thread->certification()
            ->whereHas('coaches', fn ($query) => $query->where('users.id', $user->id))
            ->exists();
    }

    public function unresolve(User $user, QaThread $thread): bool
    {
        return $this->resolve($user, $thread);
    }
}
