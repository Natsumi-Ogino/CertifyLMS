<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AiChatConversation;
use App\Models\User;

class AiChatConversationPolicy
{
    public function view(User $user, AiChatConversation $conversation): bool
    {
        return $this->owns($user, $conversation);
    }

    public function update(User $user, AiChatConversation $conversation): bool
    {
        return $this->owns($user, $conversation);
    }

    public function delete(User $user, AiChatConversation $conversation): bool
    {
        return $this->owns($user, $conversation);
    }

    public function sendMessage(User $user, AiChatConversation $conversation): bool
    {
        return $this->owns($user, $conversation);
    }

    private function owns(User $user, AiChatConversation $conversation): bool
    {
        return $user->role === UserRole::Student
            && $user->status === UserStatus::InProgress
            && $conversation->user_id === $user->id;
    }
}
