<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\AiChat\DailyLimitExceededException;
use App\Http\Requests\AiChat\StoreConversationRequest;
use App\Http\Requests\AiChat\StoreMessageRequest;
use App\Http\Requests\AiChat\UpdateConversationRequest;
use App\Models\AiChatConversation;
use App\Services\AiChat\AiChatMessagePresenter;
use App\UseCases\AiChat\SendMessageAction;
use App\UseCases\AiChat\StoreConversationAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiChatController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $latest = AiChatConversation::query()
            ->forUser($request->user())
            ->orderByDesc('last_message_at')
            ->orderByDesc('created_at')
            ->first();

        if ($latest !== null) {
            return redirect()->route('ai-chat.conversations.show', $latest);
        }

        return view('ai-chat.empty-state', [
            'aiChatAvailable' => $this->configured(),
        ]);
    }

    public function store(
        StoreConversationRequest $request,
        StoreConversationAction $storeConversation,
        SendMessageAction $sendMessage,
    ): JsonResponse|RedirectResponse {
        $result = $storeConversation(
            $request->user(),
            (string) $request->validated('source'),
            $request->validated('section_id'),
            (bool) $request->boolean('force_new'),
        );
        $conversation = $result['conversation'];

        if ($request->expectsJson()) {
            return response()->json([
                'conversation' => $this->conversationArray($conversation),
            ], $result['created'] ? 201 : 200);
        }

        $message = $request->validated('message');
        if (is_string($message) && trim($message) !== '') {
            if (! $this->configured()) {
                return redirect()->route('ai-chat.conversations.show', $conversation)
                    ->with('error', 'Gemini APIキーが未設定のため、AI相談は現在利用できません。');
            }

            try {
                $sendResult = $sendMessage($request->user(), $conversation, trim($message));
                $flash = $sendResult->failed
                    ? ['error' => 'AIが応答できませんでした。質問は履歴に保存されています。']
                    : ['success' => 'AI相談を開始しました。'];

                return redirect()->route('ai-chat.conversations.show', $conversation)->with($flash);
            } catch (DailyLimitExceededException) {
                return redirect()->route('ai-chat.conversations.show', $conversation)
                    ->with('error', '本日のAI相談の利用上限に達しました。明日0:00以降に再度ご利用ください。');
            }
        }

        return redirect()->route('ai-chat.conversations.show', $conversation);
    }

    public function show(AiChatConversation $conversation, Request $request): View|JsonResponse
    {
        $this->authorize('view', $conversation);
        $conversation->load(['messages', 'enrollment.certification', 'section']);

        if ($request->expectsJson()) {
            return response()->json([
                'conversation' => $this->conversationArray($conversation),
                'messages' => $conversation->messages
                    ->map(fn ($message) => AiChatMessagePresenter::toArray($message))
                    ->values(),
            ]);
        }

        return view('ai-chat.show', [
            'conversation' => $conversation,
            'aiChatAvailable' => $this->configured(),
        ]);
    }

    public function update(
        AiChatConversation $conversation,
        UpdateConversationRequest $request,
    ): RedirectResponse {
        $conversation->update([
            'title' => trim((string) $request->validated('title')),
            'title_source' => 'manual',
            'title_generated_at' => $conversation->title_generated_at ?? now(),
        ]);

        return redirect()->route('ai-chat.conversations.show', $conversation)
            ->with('success', '会話タイトルを変更しました。');
    }

    public function destroy(AiChatConversation $conversation, Request $request): RedirectResponse
    {
        $this->authorize('delete', $conversation);
        $conversation->delete();

        return redirect()->route('ai-chat.index')->with('success', '会話を削除しました。');
    }

    public function storeMessage(
        AiChatConversation $conversation,
        StoreMessageRequest $request,
        SendMessageAction $action,
    ): JsonResponse {
        if (! $this->configured()) {
            return response()->json([
                'message' => 'Gemini APIキーが未設定のため、AI相談は現在利用できません。',
                'error' => 'missing_api_key',
            ], 503);
        }

        try {
            $result = $action($request->user(), $conversation, trim((string) $request->validated('content')));
        } catch (DailyLimitExceededException) {
            return response()->json([
                'message' => '本日のAI相談の利用上限に達しました。',
            ], 429);
        }

        if ($result->failed) {
            return response()->json([
                'message' => 'AIが応答できませんでした。質問は履歴に保存されています。',
                'upstream_status' => $result->upstreamStatus,
                'error' => $result->errorCode,
            ], 502);
        }

        return response()->json([
            'user_message' => AiChatMessagePresenter::toArray($result->userMessage),
            'assistant_message' => AiChatMessagePresenter::toArray($result->assistantMessage),
            'conversation' => $this->conversationArray($result->conversation),
        ]);
    }

    /** @return array<string, mixed> */
    private function conversationArray(AiChatConversation $conversation): array
    {
        $conversation->loadMissing(['enrollment.certification', 'section']);

        $context = match (true) {
            $conversation->section !== null => [
                'type' => 'section',
                'label' => '📚 '.$conversation->section->title,
            ],
            $conversation->enrollment?->certification !== null => [
                'type' => 'certification',
                'label' => '🎓 '.$conversation->enrollment->certification->name,
            ],
            default => [
                'type' => 'general',
                'label' => '全般相談',
            ],
        };

        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'section_id' => $conversation->section_id,
            'enrollment_id' => $conversation->enrollment_id,
            'context' => $context,
            'last_message_at' => $conversation->last_message_at?->toISOString(),
        ];
    }

    private function configured(): bool
    {
        return trim((string) config('ai-chat.gemini.api_key')) !== '';
    }
}
