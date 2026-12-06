<?php

declare(strict_types=1);

namespace App\Exceptions\AiChat;

use RuntimeException;

final class GeminiRequestException extends RuntimeException
{
    public function __construct(
        public readonly ?int $upstreamStatus,
        public readonly string $errorCode,
    ) {
        parent::__construct('Gemini API request failed.');
    }
}
