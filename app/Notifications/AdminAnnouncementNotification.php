<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Notifications\Messages\MailMessage;

final class AdminAnnouncementNotification extends BusinessNotification
{
    public function __construct(private readonly Announcement $announcement) {}

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'notification_type' => 'admin_announcement',
            'announcement_id' => $this->announcement->id,
            'title' => $this->announcement->title,
            'message' => mb_strimwidth($this->announcement->body, 0, 100, '…'),
            'body_preview' => mb_strimwidth($this->announcement->body, 0, 100, '…'),
            'body' => $this->announcement->body,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->announcement->title)
            ->greeting($notifiable->name.'さん')
            ->line($this->announcement->body)
            ->action('通知一覧を確認する', route('notifications.index'));
    }
}
