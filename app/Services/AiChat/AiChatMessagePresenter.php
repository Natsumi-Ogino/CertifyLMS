<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Enums\AiChatMessageStatus;
use App\Models\AiChatMessage;

final class AiChatMessagePresenter
{
    /** @return array<string, mixed> */
    public static function toArray(AiChatMessage $message): array
    {
        $content = $message->content;
        if ($message->status === AiChatMessageStatus::Error && $content === '') {
            $content = 'AI が応答できませんでした。しばらく時間をおいて、同じ質問を再送してください。';
        }

        return [
            'id' => $message->id,
            'role' => $message->role->value,
            'status' => $message->status->value,
            'content' => $content,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }
}
