<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;

final class UpdateAction
{
    /** @param array{body: string} $validated */
    public function __invoke(QaReply $reply, array $validated): void
    {
        $reply->update($validated);
        $reply->thread->touch();
    }
}
