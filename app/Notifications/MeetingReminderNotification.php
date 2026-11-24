<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\MeetingReminderWindow;
use App\Models\Meeting;
use Illuminate\Notifications\Messages\MailMessage;

final class MeetingReminderNotification extends BusinessNotification
{
    public function __construct(
        private readonly Meeting $meeting,
        private readonly MeetingReminderWindow $window,
    ) {}

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        $scheduledAt = $this->meeting->scheduled_at->format('Y年n月j日 H:i');

        return [
            'notification_type' => $this->window->notificationType(),
            'title' => $this->window->title(),
            'message' => $scheduledAt.'から面談が予定されています。',
            'body_preview' => $this->meeting->topic,
            'url' => route('meetings.show', $this->meeting),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->greeting($notifiable->name.'さん')
            ->line($data['message'])
            ->line('相談内容：'.$data['body_preview'])
            ->action('面談詳細を確認する', $data['url']);
    }
}
