<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

abstract class BusinessNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, string> */
    private array $channels = ['database', 'mail'];

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    /**
     * 同じ通知内容をDB・メールへ個別送信できるよう、送信チャネルだけを変更した複製を返す。
     *
     * @param array<int, string> $channels
     */
    public function onlyVia(array $channels): static
    {
        $notification = clone $this;
        $notification->channels = $channels;

        return $notification;
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }
}
