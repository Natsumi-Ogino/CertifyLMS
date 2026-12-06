<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Models\Enrollment;
use App\Models\Section;

final readonly class AiChatContext
{
    public function __construct(
        public ?Enrollment $enrollment,
        public ?Section $section,
    ) {}
}
