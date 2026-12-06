<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Exceptions\AiChat\GeminiRequestException;
use App\Services\Contracts\GeminiGatewayContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class GeminiGateway implements GeminiGatewayContract
{
    public function generate(array $input, string $systemInstruction, ?int $maxOutputTokens = null): GeminiResponse
    {
        $apiKey = trim((string) config('ai-chat.gemini.api_key'));
        if ($apiKey === '') {
            throw new GeminiRequestException(null, 'missing_api_key');
        }

        $model = trim((string) config('ai-chat.gemini.model'));
        $endpoint = trim((string) config('ai-chat.gemini.endpoint'));
        if ($model === '' || ! str_starts_with($endpoint, 'https://')) {
            throw new GeminiRequestException(null, 'invalid_configuration');
        }

        $startedAt = hrtime(true);
        $response = $this->requestWithRetry($endpoint, $apiKey, [
            'model' => $model,
            'store' => false,
            'system_instruction' => $systemInstruction,
            'input' => $input,
            'generation_config' => [
                'max_output_tokens' => $maxOutputTokens ?? (int) config('ai-chat.gemini.max_output_tokens', 2048),
            ],
        ]);
        $responseTimeMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        if (! $response->successful()) {
            throw new GeminiRequestException($response->status(), 'upstream_http_error');
        }

        $payload = $response->json();
        $steps = is_array($payload['steps'] ?? null) ? $payload['steps'] : [];
        $text = $this->extractText($steps);
        if (($payload['status'] ?? null) !== 'completed' || $text === '') {
            throw new GeminiRequestException($response->status(), 'invalid_upstream_response');
        }

        $usage = is_array($payload['usage'] ?? null) ? $payload['usage'] : [];
        $resolvedModel = is_string($payload['model'] ?? null) && $payload['model'] !== ''
            ? $payload['model']
            : $model;

        Log::channel('ai-chat')->info('Gemini response completed.', [
            'model' => $resolvedModel,
            'input_tokens' => $this->nullableInt($usage['total_input_tokens'] ?? null),
            'output_tokens' => $this->nullableInt($usage['total_output_tokens'] ?? null),
            'total_tokens' => $this->nullableInt($usage['total_tokens'] ?? null),
            'response_time_ms' => $responseTimeMs,
        ]);

        return new GeminiResponse(
            text: $text,
            model: $resolvedModel,
            interactionId: is_string($payload['id'] ?? null) ? $payload['id'] : null,
            steps: $steps,
            inputTokens: $this->nullableInt($usage['total_input_tokens'] ?? null),
            outputTokens: $this->nullableInt($usage['total_output_tokens'] ?? null),
            totalTokens: $this->nullableInt($usage['total_tokens'] ?? null),
            responseTimeMs: $responseTimeMs,
        );
    }

    /** @param array<string, mixed> $payload */
    private function requestWithRetry(string $endpoint, string $apiKey, array $payload): Response
    {
        $maxRetries = max(0, min(4, (int) config('ai-chat.gemini.max_retries', 2)));

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->asJson()
                    ->withHeaders([
                        'x-goog-api-key' => $apiKey,
                        'Api-Revision' => (string) config('ai-chat.gemini.api_revision', '2026-05-20'),
                    ])
                    ->connectTimeout(max(1, (int) config('ai-chat.gemini.connect_timeout_seconds', 5)))
                    ->timeout(max(1, (int) config('ai-chat.gemini.timeout_seconds', 30)))
                    ->post($endpoint, $payload);
            } catch (ConnectionException) {
                if ($attempt >= $maxRetries) {
                    throw new GeminiRequestException(null, 'connection_error');
                }

                $this->backoff($attempt);

                continue;
            }

            if (! $this->isTransient($response->status()) || $attempt >= $maxRetries) {
                return $response;
            }

            $this->backoff($attempt);
        }
    }

    private function isTransient(int $status): bool
    {
        return in_array($status, [408, 429], true) || $status >= 500;
    }

    private function backoff(int $attempt): void
    {
        $baseMilliseconds = (2 ** $attempt) * 1000;
        $jitterMilliseconds = random_int(0, 250);
        usleep(($baseMilliseconds + $jitterMilliseconds) * 1000);
    }

    /** @param array<int, array<string, mixed>> $steps */
    private function extractText(array $steps): string
    {
        $parts = [];
        foreach ($steps as $step) {
            if (($step['type'] ?? null) !== 'model_output' || ! is_array($step['content'] ?? null)) {
                continue;
            }

            foreach ($step['content'] as $content) {
                if (is_array($content) && ($content['type'] ?? null) === 'text' && is_string($content['text'] ?? null)) {
                    $parts[] = $content['text'];
                }
            }
        }

        return trim(implode('', $parts));
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_int($value) || is_numeric($value) ? (int) $value : null;
    }
}
