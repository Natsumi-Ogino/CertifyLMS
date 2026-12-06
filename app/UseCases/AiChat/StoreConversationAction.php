<?php

declare(strict_types=1);

namespace App\UseCases\AiChat;

use App\Models\AiChatConversation;
use App\Models\User;
use App\Services\AiChat\AiChatContextResolver;
use Illuminate\Support\Facades\DB;

final class StoreConversationAction
{
    public function __construct(private readonly AiChatContextResolver $contextResolver) {}

    /** @return array{conversation: AiChatConversation, created: bool} */
    public function __invoke(User $student, string $source, ?string $sectionId, bool $forceNew = false): array
    {
        $context = $this->contextResolver->resolve($student, $sectionId);

        return DB::transaction(function () use ($student, $source, $context, $forceNew): array {
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            if ($source === 'widget' && $context->section !== null && ! $forceNew) {
                $existing = AiChatConversation::query()
                    ->forUser($student)
                    ->where('enrollment_id', $context->enrollment?->id)
                    ->where('section_id', $context->section->id)
                    ->orderByDesc('last_message_at')
                    ->orderByDesc('created_at')
                    ->first();

                if ($existing !== null) {
                    return ['conversation' => $existing, 'created' => false];
                }
            }

            $conversation = AiChatConversation::create([
                'user_id' => $student->id,
                'enrollment_id' => $context->enrollment?->id,
                'section_id' => $context->section?->id,
                'title' => '新しい相談',
                'title_source' => 'default',
            ]);

            return ['conversation' => $conversation, 'created' => true];
        });
    }
}
