<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiChatMessageRole;
use App\Enums\AiChatMessageStatus;
use App\Models\AiChatConversation;
use App\Models\AiChatMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AiChatMessage> */
class AiChatMessageFactory extends Factory
{
    protected $model = AiChatMessage::class;

    public function definition(): array
    {
        return [
            'ai_chat_conversation_id' => AiChatConversation::factory(),
            'role' => AiChatMessageRole::User->value,
            'status' => AiChatMessageStatus::Completed->value,
            'content' => fake()->sentence(),
        ];
    }

    public function assistant(): static
    {
        return $this->state(fn () => [
            'role' => AiChatMessageRole::Assistant->value,
            'status' => AiChatMessageStatus::Completed->value,
            'model' => 'gemini-test',
        ]);
    }

    public function error(): static
    {
        return $this->assistant()->state(fn () => [
            'status' => AiChatMessageStatus::Error->value,
            'content' => '',
            'error_code' => 'upstream_error',
            'error_detail' => '503',
            'upstream_status' => 503,
        ]);
    }
}
