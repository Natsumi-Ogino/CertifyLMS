<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\BusinessNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

final class BusinessNotificationService
{
    public function canReceive(User $recipient): bool
    {
        return $recipient->status === UserStatus::InProgress
            && in_array($recipient->role, [UserRole::Student, UserRole::Coach], true);
    }

    public function send(User $recipient, BusinessNotification $notification): ?bool
    {
        if (! $this->canReceive($recipient)) {
            return null;
        }

        $recipient->notify($notification->onlyVia(['database'])->afterCommit());

        try {
            $recipient->notify($notification->onlyVia(['mail'])->afterCommit());
        } catch (Throwable $exception) {
            Log::error('業務通知メールの送信に失敗しました。', [
                'notification' => $notification::class,
                'recipient_id' => $recipient->id,
                'exception' => $exception,
            ]);

            return false;
        }

        return true;
    }
}
