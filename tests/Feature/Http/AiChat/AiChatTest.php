<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AiChat;

use App\Enums\AiChatMessageRole;
use App\Enums\AiChatMessageStatus;
use App\Exceptions\AiChat\GeminiRequestException;
use App\Models\AiChatConversation;
use App\Models\AiChatDailyUsage;
use App\Models\AiChatMessage;
use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Part;
use App\Models\Section;
use App\Models\User;
use App\Services\AiChat\GeminiResponse;
use App\Services\Contracts\GeminiGatewayContract;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AiChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ai-chat.enabled', true);
        config()->set('ai-chat.gemini.api_key', 'test-key');
        config()->set('ai-chat.auto_title_enabled', false);
        config()->set('ai-chat.daily_limit', 50);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_feature_off_disables_route(): void
    {
        config()->set('ai-chat.enabled', false);
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->get('/ai-chat')->assertNotFound();
    }

    public function test_only_in_progress_student_can_access(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();

        $this->actingAs($coach)->get('/ai-chat')->assertForbidden();
        $this->actingAs($graduated)->get('/ai-chat')->assertForbidden();
    }

    public function test_navigation_and_widget_follow_feature_role_and_status_rules(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-ai-chat-widget', false)
            ->assertSee('AI 相談');

        config()->set('ai-chat.enabled', false);
        $this->actingAs($student)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('data-ai-chat-widget', false)
            ->assertDontSee('AI 相談');

        config()->set('ai-chat.enabled', true);
        $coach = User::factory()->coach()->inProgress()->create();
        $this->actingAs($coach)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('data-ai-chat-widget', false);
    }

    public function test_widget_reuses_latest_conversation_for_same_student_enrollment_and_section(): void
    {
        [$student, , $section] = $this->learningContext();

        $first = $this->actingAs($student)->postJson('/ai-chat/conversations', [
            'source' => 'widget',
            'section_id' => $section->id,
        ])->assertCreated()->json('conversation.id');

        $second = $this->actingAs($student)->postJson('/ai-chat/conversations', [
            'source' => 'widget',
            'section_id' => $section->id,
        ])->assertOk()->json('conversation.id');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('ai_chat_conversations', 1);
    }

    public function test_conversation_json_contains_original_context_for_widget_restore(): void
    {
        [$student, $enrollment, $section] = $this->learningContext();
        $conversation = AiChatConversation::create([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'section_id' => $section->id,
            'title' => '教材相談',
            'title_source' => 'manual',
        ]);

        $this->actingAs($student)
            ->getJson("/ai-chat/conversations/{$conversation->id}")
            ->assertOk()
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonPath('conversation.context.type', 'section')
            ->assertJsonPath('conversation.context.label', '📚 '.$section->title);
    }

    public function test_explicit_full_screen_creation_makes_separate_conversations(): void
    {
        [$student] = $this->learningContext();

        $this->actingAs($student)->post('/ai-chat/conversations', ['source' => 'full-screen']);
        $this->actingAs($student)->post('/ai-chat/conversations', ['source' => 'full-screen']);

        $this->assertDatabaseCount('ai_chat_conversations', 2);
    }

    public function test_explicit_new_widget_conversation_does_not_reuse_same_section(): void
    {
        [$student, , $section] = $this->learningContext();

        $first = $this->actingAs($student)->postJson('/ai-chat/conversations', [
            'source' => 'widget',
            'section_id' => $section->id,
        ])->assertCreated()->json('conversation.id');

        $second = $this->actingAs($student)->postJson('/ai-chat/conversations', [
            'source' => 'widget',
            'section_id' => $section->id,
            'force_new' => true,
        ])->assertCreated()->json('conversation.id');

        $this->assertNotSame($first, $second);
        $this->assertDatabaseCount('ai_chat_conversations', 2);
    }

    public function test_student_cannot_attach_unowned_section_context(): void
    {
        [$student] = $this->learningContext();
        [, , $otherSection] = $this->learningContext(User::factory()->student()->inProgress()->create());

        $this->actingAs($student)->postJson('/ai-chat/conversations', [
            'source' => 'widget',
            'section_id' => $otherSection->id,
        ])->assertNotFound();

        $this->assertDatabaseCount('ai_chat_conversations', 0);
    }

    public function test_section_context_is_revalidated_before_every_send(): void
    {
        [$student, $enrollment, $section] = $this->learningContext();
        $conversation = AiChatConversation::create([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'section_id' => $section->id,
            'title' => '教材相談',
            'title_source' => 'manual',
        ]);
        $section->update(['status' => 'draft', 'published_at' => null]);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '非公開教材を送らない'])
            ->assertNotFound();

        $this->assertDatabaseCount('ai_chat_messages', 0);
        $this->assertDatabaseCount('ai_chat_daily_usages', 0);
    }

    public function test_non_owner_cannot_view_update_delete_or_send(): void
    {
        [$owner, $enrollment] = $this->learningContext();
        $stranger = User::factory()->student()->inProgress()->create();
        $conversation = $this->conversation($owner, $enrollment);

        $this->actingAs($stranger)->get("/ai-chat/conversations/{$conversation->id}")->assertForbidden();
        $this->actingAs($stranger)->patch("/ai-chat/conversations/{$conversation->id}", ['title' => '侵入'])->assertForbidden();
        $this->actingAs($stranger)->delete("/ai-chat/conversations/{$conversation->id}")->assertForbidden();
        $this->actingAs($stranger)->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '侵入'])->assertForbidden();
    }

    public function test_successful_message_stores_metadata_but_does_not_expose_it_in_json(): void
    {
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);
        $this->fakeGemini([$this->geminiResponse('安全な回答です。')]);

        $response = $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '質問です。'])
            ->assertOk()
            ->assertJsonPath('assistant_message.content', '安全な回答です。')
            ->assertJsonMissingPath('assistant_message.model')
            ->assertJsonMissingPath('assistant_message.output_tokens')
            ->assertJsonMissingPath('assistant_message.response_time_ms');

        $this->assertSame('安全な回答です。', $response->json('assistant_message.content'));
        $this->assertDatabaseHas('ai_chat_messages', [
            'ai_chat_conversation_id' => $conversation->id,
            'role' => AiChatMessageRole::Assistant->value,
            'status' => AiChatMessageStatus::Completed->value,
            'model' => 'gemini-test',
            'input_tokens' => 10,
            'output_tokens' => 20,
            'total_tokens' => 30,
            'response_time_ms' => 250,
        ]);
    }

    public function test_gemini_receives_qualification_section_body_and_recent_history(): void
    {
        [$student, $enrollment, $section] = $this->learningContext();
        $section->update(['title' => '二分探索', 'body' => '探索範囲を半分ずつ狭めます。']);
        $conversation = AiChatConversation::create([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'section_id' => $section->id,
            'title' => '教材相談',
            'title_source' => 'manual',
        ]);
        AiChatMessage::create([
            'ai_chat_conversation_id' => $conversation->id,
            'role' => AiChatMessageRole::User->value,
            'status' => AiChatMessageStatus::Completed->value,
            'content' => '前の質問',
        ]);
        AiChatMessage::create([
            'ai_chat_conversation_id' => $conversation->id,
            'role' => AiChatMessageRole::Assistant->value,
            'status' => AiChatMessageStatus::Completed->value,
            'content' => '前の回答',
        ]);

        $gateway = Mockery::mock(GeminiGatewayContract::class);
        $gateway->shouldReceive('generate')
            ->once()
            ->withArgs(function (array $input, string $instruction): bool {
                $serialized = json_encode($input, JSON_UNESCAPED_UNICODE);

                return is_string($serialized)
                    && str_contains($serialized, '前の質問')
                    && str_contains($serialized, '前の回答')
                    && str_contains($serialized, '今回の質問')
                    && str_contains($instruction, '二分探索')
                    && str_contains($instruction, '探索範囲を半分ずつ狭めます。');
            })
            ->andReturn($this->geminiResponse('文脈に沿った回答'));
        $this->app->instance(GeminiGatewayContract::class, $gateway);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '今回の質問'])
            ->assertOk();
    }

    public function test_ai_failure_keeps_question_and_error_message(): void
    {
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);
        $this->fakeGemini([new GeminiRequestException(503, 'upstream_http_error')]);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '消してはいけない質問'])
            ->assertStatus(502)
            ->assertJsonPath('upstream_status', 503);

        $this->assertDatabaseHas('ai_chat_messages', [
            'ai_chat_conversation_id' => $conversation->id,
            'role' => AiChatMessageRole::User->value,
            'content' => '消してはいけない質問',
        ]);
        $this->assertDatabaseHas('ai_chat_messages', [
            'ai_chat_conversation_id' => $conversation->id,
            'role' => AiChatMessageRole::Assistant->value,
            'status' => AiChatMessageStatus::Error->value,
            'upstream_status' => 503,
        ]);
    }

    public function test_daily_limit_counts_failures_and_is_not_refunded_by_deleting_conversation(): void
    {
        config()->set('ai-chat.daily_limit', 1);
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);
        $this->fakeGemini([new GeminiRequestException(503, 'upstream_http_error')]);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '失敗も一回'])
            ->assertStatus(502);
        $this->actingAs($student)->delete("/ai-chat/conversations/{$conversation->id}")->assertRedirect('/ai-chat');

        $next = $this->conversation($student, $enrollment);
        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$next->id}/messages", ['content' => '上限超過'])
            ->assertStatus(429);

        $this->assertDatabaseHas('ai_chat_daily_usages', [
            'user_id' => $student->id,
            'usage_date' => now()->toDateString(),
            'send_count' => 1,
        ]);
    }

    public function test_daily_limit_resets_at_next_jst_date(): void
    {
        config()->set('ai-chat.daily_limit', 1);
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-05 23:59:00', 'Asia/Tokyo'));
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);
        $this->fakeGemini([$this->geminiResponse('1日目'), $this->geminiResponse('2日目')]);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '1日目'])
            ->assertOk();

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-06 00:00:00', 'Asia/Tokyo'));
        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '2日目'])
            ->assertOk();

        $this->assertSame(2, AiChatDailyUsage::query()->count());
    }

    public function test_missing_api_key_returns_guidance_without_consuming_quota(): void
    {
        config()->set('ai-chat.gemini.api_key', null);
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '質問'])
            ->assertStatus(503)
            ->assertJsonPath('error', 'missing_api_key');

        $this->assertDatabaseCount('ai_chat_messages', 0);
        $this->assertDatabaseCount('ai_chat_daily_usages', 0);
    }

    public function test_manual_title_is_never_overwritten_by_ai(): void
    {
        config()->set('ai-chat.auto_title_enabled', true);
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);

        $this->actingAs($student)
            ->patch("/ai-chat/conversations/{$conversation->id}", ['title' => '手動タイトル'])
            ->assertRedirect();

        $this->fakeGemini([$this->geminiResponse('回答')]);
        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '質問'])
            ->assertOk();

        $this->assertSame('手動タイトル', $conversation->fresh()->title);
        $this->assertSame('manual', $conversation->fresh()->title_source);
    }

    public function test_title_is_generated_only_after_first_success(): void
    {
        config()->set('ai-chat.auto_title_enabled', true);
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);

        $gateway = Mockery::mock(GeminiGatewayContract::class);
        $gateway->shouldReceive('generate')->once()->ordered()->andReturn($this->geminiResponse('最初の回答'));
        $gateway->shouldReceive('generate')
            ->with(Mockery::type('array'), Mockery::type('string'), 512)
            ->once()
            ->ordered()
            ->andReturn($this->geminiResponse('二分探索の考え方'));
        $gateway->shouldReceive('generate')->once()->ordered()->andReturn($this->geminiResponse('二回目の回答'));
        $this->app->instance(GeminiGatewayContract::class, $gateway);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '最初の質問'])
            ->assertOk();
        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '二回目の質問'])
            ->assertOk();

        $conversation->refresh();
        $this->assertSame('二分探索の考え方', $conversation->title);
        $this->assertSame('auto', $conversation->title_source);
        $this->assertNotNull($conversation->title_generated_at);
    }

    public function test_failed_title_generation_is_retried_after_next_successful_answer(): void
    {
        config()->set('ai-chat.auto_title_enabled', true);
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);

        $gateway = Mockery::mock(GeminiGatewayContract::class);
        $gateway->shouldReceive('generate')->once()->ordered()->andReturn($this->geminiResponse('最初の回答'));
        $gateway->shouldReceive('generate')
            ->with(Mockery::type('array'), Mockery::type('string'), 512)
            ->once()
            ->ordered()
            ->andThrow(new GeminiRequestException(200, 'invalid_upstream_response'));
        $gateway->shouldReceive('generate')->once()->ordered()->andReturn($this->geminiResponse('二回目の回答'));
        $gateway->shouldReceive('generate')
            ->with(Mockery::type('array'), Mockery::type('string'), 512)
            ->once()
            ->ordered()
            ->andReturn($this->geminiResponse('再試行後のタイトル'));
        $this->app->instance(GeminiGatewayContract::class, $gateway);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '最初の質問'])
            ->assertOk();

        $conversation->refresh();
        $this->assertSame('default', $conversation->title_source);
        $this->assertNull($conversation->title_generated_at);

        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => '二回目の質問'])
            ->assertOk();

        $conversation->refresh();
        $this->assertSame('再試行後のタイトル', $conversation->title);
        $this->assertSame('auto', $conversation->title_source);
        $this->assertNotNull($conversation->title_generated_at);
    }

    public function test_title_and_message_length_limits_are_enforced(): void
    {
        [$student, $enrollment] = $this->learningContext();
        $conversation = $this->conversation($student, $enrollment);

        $this->actingAs($student)
            ->patch("/ai-chat/conversations/{$conversation->id}", ['title' => str_repeat('あ', 101)])
            ->assertSessionHasErrors('title');
        $this->actingAs($student)
            ->postJson("/ai-chat/conversations/{$conversation->id}/messages", ['content' => str_repeat('あ', 2001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('content');
    }

    /** @return array{User, Enrollment, Section} */
    private function learningContext(?User $student = null): array
    {
        $student ??= User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $part = Part::factory()->published()->forCertification($certification)->create();
        $chapter = Chapter::factory()->published()->forPart($part)->create();
        $section = Section::factory()->published()->forChapter($chapter)->create();
        $enrollment = Enrollment::factory()->for($student)->for($certification)->learning()->create();
        $student->update(['default_enrollment_id' => $enrollment->id]);
        $student->refresh();

        return [$student, $enrollment, $section];
    }

    private function conversation(User $student, Enrollment $enrollment): AiChatConversation
    {
        return AiChatConversation::create([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'title' => '新しい相談',
            'title_source' => 'default',
        ]);
    }

    private function geminiResponse(string $text): GeminiResponse
    {
        return new GeminiResponse(
            text: $text,
            model: 'gemini-test',
            interactionId: 'interaction-test',
            steps: [[
                'type' => 'model_output',
                'content' => [['type' => 'text', 'text' => $text]],
            ]],
            inputTokens: 10,
            outputTokens: 20,
            totalTokens: 30,
            responseTimeMs: 250,
        );
    }

    /** @param array<int, GeminiResponse|\Throwable> $results */
    private function fakeGemini(array $results): void
    {
        $this->app->instance(GeminiGatewayContract::class, new class($results) implements GeminiGatewayContract
        {
            /** @param array<int, GeminiResponse|\Throwable> $results */
            public function __construct(private array $results) {}

            public function generate(array $input, string $systemInstruction, ?int $maxOutputTokens = null): GeminiResponse
            {
                $result = array_shift($this->results);
                if ($result instanceof \Throwable) {
                    throw $result;
                }
                if (! $result instanceof GeminiResponse) {
                    throw new RuntimeException('Fake Gemini response queue is empty.');
                }

                return $result;
            }
        });
    }
}
