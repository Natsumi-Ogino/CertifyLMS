<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\QaReply;
use Illuminate\Notifications\Messages\MailMessage;

final class QaReplyReceivedNotification extends BusinessNotification
{
    public function __construct(private readonly QaReply $reply) {}

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'notification_type' => 'qa_reply_received',
            'title' => '質問に回答が届きました',
            'message' => '「'.$this->reply->thread->title.'」に回答が投稿されました。',
            'body_preview' => mb_strimwidth($this->reply->body, 0, 100, '…'),
            'url' => route('qa-board.show', $this->reply->qa_thread_id).'#reply-'.$this->reply->id,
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
            ->action('回答を確認する', $data['url']);
    }
}
