<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AiChatMessageRole;
use App\Enums\AiChatMessageStatus;
use App\Models\AiChatConversation;
use App\Models\AiChatMessage;
use App\Models\Section;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

final class AiChatSeeder extends Seeder
{
    public function run(): void
    {
        $student = User::query()
            ->with(['enrollments.certification'])
            ->where('email', 'student@certify-lms.test')
            ->first();

        if ($student === null || $student->enrollments->isEmpty()) {
            $this->command?->warn('AiChatSeeder: 固定受講生または受講登録が見つかりません。');

            return;
        }

        $enrollment = $student->enrollments->first();
        $section = Section::query()
            ->published()
            ->whereHas('chapter.part', fn ($query) => $query->where('certification_id', $enrollment->certification_id))
            ->first();
        $now = CarbonImmutable::now();

        $sectionConversation = AiChatConversation::create([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'section_id' => $section?->id,
            'title' => '教材の重要ポイント整理',
            'title_source' => 'auto',
            'title_generated_at' => $now->subDays(2),
            'last_message_at' => $now->subDays(2),
        ]);
        $this->createCompletedExchange(
            $sectionConversation,
            'このセクションの重要ポイントを整理してください。',
            '重要な用語を確認し、例題で使い方を確かめ、最後に自分の言葉で説明できるか確認しましょう。',
            $now->subDays(2),
        );

        $generalConversation = AiChatConversation::create([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'section_id' => null,
            'title' => '学習計画の立て直し',
            'title_source' => 'manual',
            'title_generated_at' => $now->subDays(5),
            'last_message_at' => $now->subDays(5),
        ]);
        $this->createCompletedExchange(
            $generalConversation,
            '今週の学習が遅れています。どう立て直せばよいですか。',
            '残りの日数を確認し、必須範囲を小さな単位に分け、毎日の終了条件を決めましょう。',
            $now->subDays(5),
        );

        $errorConversation = AiChatConversation::create([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'section_id' => null,
            'title' => '再送確認用の相談',
            'title_source' => 'manual',
            'title_generated_at' => $now->subDay(),
            'last_message_at' => $now->subDay(),
        ]);
        $this->createMessage($errorConversation, AiChatMessageRole::User, AiChatMessageStatus::Completed, '模試前日に確認することを教えてください。', $now->subDay());
        $error = $this->createMessage($errorConversation, AiChatMessageRole::Assistant, AiChatMessageStatus::Error, '', $now->subDay()->addSecond());
        $error->update([
            'error_code' => 'upstream_http_error',
            'error_detail' => '503',
            'upstream_status' => 503,
        ]);
    }

    private function createCompletedExchange(
        AiChatConversation $conversation,
        string $question,
        string $answer,
        CarbonImmutable $createdAt,
    ): void {
        $this->createMessage($conversation, AiChatMessageRole::User, AiChatMessageStatus::Completed, $question, $createdAt);
        $assistant = $this->createMessage($conversation, AiChatMessageRole::Assistant, AiChatMessageStatus::Completed, $answer, $createdAt->addSecond());
        $assistant->update([
            'model' => 'gemini-3.8-flash',
            'input_tokens' => 120,
            'output_tokens' => 48,
            'total_tokens' => 168,
            'response_time_ms' => 820,
            'provider_steps' => [[
                'type' => 'model_output',
                'content' => [['type' => 'text', 'text' => $answer]],
            ]],
        ]);
    }

    private function createMessage(
        AiChatConversation $conversation,
        AiChatMessageRole $role,
        AiChatMessageStatus $status,
        string $content,
        CarbonImmutable $createdAt,
    ): AiChatMessage {
        $message = AiChatMessage::create([
            'ai_chat_conversation_id' => $conversation->id,
            'role' => $role->value,
            'status' => $status->value,
            'content' => $content,
        ]);
        $message->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $message;
    }
}
