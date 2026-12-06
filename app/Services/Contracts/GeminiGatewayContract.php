<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Services\AiChat\GeminiResponse;

interface GeminiGatewayContract
{
    /**
     * @param array<int, array<string, mixed>> $input
     */
    public function generate(array $input, string $systemInstruction, ?int $maxOutputTokens = null): GeminiResponse;
}
