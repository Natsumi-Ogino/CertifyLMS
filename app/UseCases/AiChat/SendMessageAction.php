<?php

declare(strict_types=1);

namespace App\UseCases\AiChat;

use App\Enums\AiChatMessageRole;
use App\Enums\AiChatMessageStatus;
use App\Exceptions\AiChat\DailyLimitExceededException;
use App\Exceptions\AiChat\GeminiRequestException;
use App\Models\AiChatConversation;
use App\Models\AiChatDailyUsage;
use App\Models\AiChatMessage;
use App\Models\User;
use App\Services\AiChat\AiChatContextResolver;
use App\Services\AiChat\AiChatPromptBuilder;
use App\Services\AiChat\SendMessageResult;
use App\Services\Contracts\GeminiGatewayContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class SendMessageAction
{
    public function __construct(
        private readonly GeminiGatewayContract $gemini,
        private readonly AiChatPromptBuilder $promptBuilder,
        private readonly AiChatContextResolver $contextResolver,
    ) {}

    public function __invoke(User $student, AiChatConversation $conversation, string $content): SendMessageResult
    {
        if ($conversation->section_id !== null) {
            $this->contextResolver->resolve($student, $conversation->section_id);
        }

        [$userMessage, $assistantMessage] = $this->reserve($student, $conversation, $content);

        try {
            $response = $this->gemini->generate(
                $this->promptBuilder->recentInput($conversation),
                $this->promptBuilder->systemInstruction($conversation),
            );

            $assistantMessage->update([
                'status' => AiChatMessageStatus::Completed->value,
                'content' => $response->text,
                'model' => $response->model,
                'input_tokens' => $response->inputTokens,
                'output_tokens' => $response->outputTokens,
                'total_tokens' => $response->totalTokens,
                'response_time_ms' => $response->responseTimeMs,
                'provider_interaction_id' => $response->interactionId,
                'provider_steps' => $response->steps,
            ]);
            $conversation->update(['last_message_at' => $assistantMessage->updated_at]);
            $this->generateInitialTitle($conversation, $content, $response->text);

            return new SendMessageResult($userMessage, $assistantMessage->fresh(), $conversation->fresh());
        } catch (GeminiRequestException $exception) {
            $this->markFailed($assistantMessage, $exception->errorCode, $exception->upstreamStatus);

            return new SendMessageResult(
                $userMessage,
                $assistantMessage->fresh(),
                $conversation->fresh(),
                true,
                $exception->upstreamStatus,
                $exception->errorCode,
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailed($assistantMessage, 'internal_error', null);

            return new SendMessageResult(
                $userMessage,
                $assistantMessage->fresh(),
                $conversation->fresh(),
                true,
                null,
                'internal_error',
            );
        }
    }

    /** @return array{AiChatMessage, AiChatMessage} */
    private function reserve(User $student, AiChatConversation $conversation, string $content): array
    {
        return DB::transaction(function () use ($student, $conversation, $content): array {
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $usage = AiChatDailyUsage::query()->firstOrCreate([
                'user_id' => $student->id,
                'usage_date' => now()->toDateString(),
            ], ['send_count' => 0]);
            $usage->refresh();

            $limit = max(1, (int) config('ai-chat.daily_limit', 50));
            if ($usage->send_count >= $limit) {
                throw new DailyLimitExceededException;
            }
            $usage->increment('send_count');

            $userMessage = AiChatMessage::create([
                'ai_chat_conversation_id' => $conversation->id,
                'role' => AiChatMessageRole::User->value,
                'status' => AiChatMessageStatus::Completed->value,
                'content' => $content,
            ]);
            $assistantMessage = AiChatMessage::create([
                'ai_chat_conversation_id' => $conversation->id,
                'role' => AiChatMessageRole::Assistant->value,
                'status' => AiChatMessageStatus::Pending->value,
                'content' => '',
            ]);
            $conversation->update(['last_message_at' => $userMessage->created_at]);

            return [$userMessage, $assistantMessage];
        });
    }

    private function markFailed(AiChatMessage $message, string $code, ?int $status): void
    {
        $message->update([
            'status' => AiChatMessageStatus::Error->value,
            'content' => '',
            'upstream_status' => $status,
            'error_code' => $code,
            'error_detail' => $status !== null ? (string) $status : $code,
        ]);

        Log::channel('ai-chat')->warning('Gemini response failed.', [
            'conversation_id' => $message->ai_chat_conversation_id,
            'message_id' => $message->id,
            'error_code' => $code,
            'upstream_status' => $status,
        ]);
    }

    private function generateInitialTitle(AiChatConversation $conversation, string $question, string $answer): void
    {
        $claimed = AiChatConversation::query()
            ->whereKey($conversation->id)
            ->where('title_source', 'default')
            ->whereNull('title_generated_at')
            ->update(['title_generated_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        if (! (bool) config('ai-chat.auto_title_enabled', true)) {
            return;
        }

        try {
            $titleMaxOutputTokens = max(
                128,
                min(2048, (int) config('ai-chat.gemini.title_max_output_tokens', 512)),
            );
            $response = $this->gemini->generate([
                [
                    'type' => 'user_input',
                    'content' => [[
                        'type' => 'text',
                        'text' => "質問:\n{$question}\n\n回答:\n{$answer}",
                    ]],
                ],
            ], 'この学習相談に日本語で簡潔な会話タイトルを付けてください。タイトルだけを100文字以内で返し、引用符や説明は付けないでください。', $titleMaxOutputTokens);

            $title = trim(preg_replace('/[\r\n]+/u', ' ', $response->text) ?? '');
            if ($title !== '') {
                AiChatConversation::query()
                    ->whereKey($conversation->id)
                    ->where('title_source', 'default')
                    ->update([
                        'title' => Str::limit($title, 100, ''),
                        'title_source' => 'auto',
                    ]);
            }
        } catch (Throwable $exception) {
            AiChatConversation::query()
                ->whereKey($conversation->id)
                ->where('title_source', 'default')
                ->update(['title_generated_at' => null]);

            Log::channel('ai-chat')->warning('AI chat title generation failed.', [
                'conversation_id' => $conversation->id,
                'exception' => $exception::class,
                'error_code' => $exception instanceof GeminiRequestException ? $exception->errorCode : null,
                'upstream_status' => $exception instanceof GeminiRequestException ? $exception->upstreamStatus : null,
            ]);
        }
    }
}
