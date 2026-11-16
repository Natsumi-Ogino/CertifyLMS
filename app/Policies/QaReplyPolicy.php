<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

class QaReplyPolicy
{
    public function create(User $user, QaThread $thread): bool
    {
        if (! app(QaThreadPolicy::class)->view($user, $thread)) {
            return false;
        }

        if ($user->role === UserRole::Student) {
            return true;
        }

        if ($user->role !== UserRole::Coach) {
            return false;
        }

        return $thread->certification()
            ->whereHas('coaches', fn ($query) => $query->where('users.id', $user->id))
            ->exists();
    }

    public function update(User $user, QaReply $reply): bool
    {
        return in_array($user->role, [UserRole::Student, UserRole::Coach], true)
            && $reply->user_id === $user->id;
    }

    public function delete(User $user, QaReply $reply): bool
    {
        return $user->role === UserRole::Admin || $this->update($user, $reply);
    }
}
