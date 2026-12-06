<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Models\AiChatConversation;
use App\Models\AiChatMessage;

final readonly class SendMessageResult
{
    public function __construct(
        public AiChatMessage $userMessage,
        public AiChatMessage $assistantMessage,
        public AiChatConversation $conversation,
        public bool $failed = false,
        public ?int $upstreamStatus = null,
        public ?string $errorCode = null,
    ) {}
}
