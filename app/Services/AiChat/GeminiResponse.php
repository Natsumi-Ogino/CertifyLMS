<?php

declare(strict_types=1);

namespace App\Services\AiChat;

final readonly class GeminiResponse
{
    /**
     * @param array<int, array<string, mixed>> $steps
     */
    public function __construct(
        public string $text,
        public string $model,
        public ?string $interactionId,
        public array $steps,
        public ?int $inputTokens,
        public ?int $outputTokens,
        public ?int $totalTokens,
        public int $responseTimeMs,
    ) {}
}
