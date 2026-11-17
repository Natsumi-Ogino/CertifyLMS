<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ChatMessage;
use Illuminate\Notifications\Messages\MailMessage;

final class ChatMessageReceivedNotification extends BusinessNotification
{
    public function __construct(private readonly ChatMessage $message) {}

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        $senderName = $this->message->sender->name;

        return [
            'notification_type' => 'chat_message_received',
            'title' => '新しいチャットメッセージ',
            'message' => $senderName.'さんからメッセージが届きました。',
            'body_preview' => mb_strimwidth($this->message->body, 0, 100, '…'),
            'url' => route('chat.show', $this->message->chat_room_id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->greeting($notifiable->name.'さん')
            ->line($data['message'])
            ->line($data['body_preview'])
            ->action('チャットを確認する', $data['url']);
    }
}
