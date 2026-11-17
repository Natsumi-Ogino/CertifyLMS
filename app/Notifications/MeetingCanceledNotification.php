<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Meeting;
use Illuminate\Notifications\Messages\MailMessage;

final class MeetingCanceledNotification extends BusinessNotification
{
    public function __construct(private readonly Meeting $meeting) {}

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        $scheduledAt = $this->meeting->scheduled_at->format('Y年n月j日 H:i');

        return [
            'notification_type' => 'meeting_canceled',
            'title' => '面談がキャンセルされました',
            'message' => $scheduledAt.'からの面談がキャンセルされました。',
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
            ->action('面談詳細を確認する', $data['url']);
    }
}
