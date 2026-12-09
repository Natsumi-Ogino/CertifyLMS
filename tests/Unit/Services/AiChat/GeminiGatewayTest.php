<?php

declare(strict_types=1);

namespace Tests\Unit\Services\AiChat;

use App\Exceptions\AiChat\GeminiRequestException;
use App\Services\AiChat\GeminiGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('external-api')]
class GeminiGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ai-chat.gemini', [
            'api_key' => 'secret-test-key',
            'model' => 'gemini-test',
            'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/interactions',
            'api_revision' => '2026-05-20',
            'timeout_seconds' => 5,
            'connect_timeout_seconds' => 2,
            'max_retries' => 0,
            'max_output_tokens' => 512,
        ]);
    }

    public function test_sends_stateless_interaction_and_parses_observability_metadata(): void
    {
        Http::fake([
            '*' => Http::response([
                'id' => 'interaction-1',
                'status' => 'completed',
                'model' => 'gemini-test-stable',
                'usage' => [
                    'total_input_tokens' => 12,
                    'total_output_tokens' => 8,
                    'total_tokens' => 20,
                ],
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'text', 'text' => '回答です。']],
                ]],
            ], 200),
        ]);

        $input = [[
            'type' => 'user_input',
            'content' => [['type' => 'text', 'text' => '質問です。']],
        ]];
        $result = app(GeminiGateway::class)->generate($input, '学習支援をしてください。');

        $this->assertSame('回答です。', $result->text);
        $this->assertSame('gemini-test-stable', $result->model);
        $this->assertSame(12, $result->inputTokens);
        $this->assertSame(8, $result->outputTokens);
        $this->assertSame(20, $result->totalTokens);
        $this->assertSame('interaction-1', $result->interactionId);

        Http::assertSent(function (Request $request) use ($input): bool {
            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/interactions'
                && $request->hasHeader('x-goog-api-key', 'secret-test-key')
                && $request->hasHeader('Api-Revision', '2026-05-20')
                && $request['store'] === false
                && $request['model'] === 'gemini-test'
                && $request['input'] === $input
                && $request['system_instruction'] === '学習支援をしてください。';
        });
    }

    public function test_rejects_missing_api_key_without_sending_request(): void
    {
        config()->set('ai-chat.gemini.api_key', null);
        Http::fake();

        try {
            app(GeminiGateway::class)->generate([], 'instruction');
            $this->fail('GeminiRequestException was not thrown.');
        } catch (GeminiRequestException $exception) {
            $this->assertSame('missing_api_key', $exception->errorCode);
            $this->assertNull($exception->upstreamStatus);
        }

        Http::assertNothingSent();
    }

    public function test_does_not_include_upstream_response_body_in_exception(): void
    {
        Http::fake(['*' => Http::response([
            'error' => ['message' => 'sensitive upstream detail'],
        ], 403)]);

        try {
            app(GeminiGateway::class)->generate([], 'instruction');
            $this->fail('GeminiRequestException was not thrown.');
        } catch (GeminiRequestException $exception) {
            $this->assertSame(403, $exception->upstreamStatus);
            $this->assertStringNotContainsString('sensitive upstream detail', $exception->getMessage());
        }
    }

    public function test_connection_error_is_wrapped_without_leaking_transport_details(): void
    {
        Http::fake(static function (): never {
            throw new ConnectionException('sensitive transport detail');
        });

        try {
            app(GeminiGateway::class)->generate([], 'instruction');
            $this->fail('GeminiRequestException was not thrown.');
        } catch (GeminiRequestException $exception) {
            $this->assertSame('connection_error', $exception->errorCode);
            $this->assertNull($exception->upstreamStatus);
            $this->assertStringNotContainsString('sensitive transport detail', $exception->getMessage());
        }
    }

    public function test_empty_completed_response_is_rejected(): void
    {
        Http::fake(['*' => Http::response([
            'id' => 'interaction-empty',
            'status' => 'completed',
            'steps' => [],
        ], 200)]);

        try {
            app(GeminiGateway::class)->generate([], 'instruction');
            $this->fail('GeminiRequestException was not thrown.');
        } catch (GeminiRequestException $exception) {
            $this->assertSame('invalid_upstream_response', $exception->errorCode);
            $this->assertSame(200, $exception->upstreamStatus);
        }
    }

    public function test_transient_error_is_retried_and_then_succeeds(): void
    {
        config()->set('ai-chat.gemini.max_retries', 1);
        Http::fakeSequence()
            ->pushStatus(503)
            ->push([
                'id' => 'interaction-retried',
                'status' => 'completed',
                'model' => 'gemini-test',
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'text', 'text' => '再試行後の回答']],
                ]],
            ], 200);

        $result = app(GeminiGateway::class)->generate([], 'instruction');

        $this->assertSame('再試行後の回答', $result->text);
        Http::assertSentCount(2);
    }
}
