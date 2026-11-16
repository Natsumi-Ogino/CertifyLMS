<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;

final class StoreAction
{
    /** @param array{certification_id: string, title: string, body: string} $validated */
    public function __invoke(User $author, array $validated): QaThread
    {
        return QaThread::create([
            ...$validated,
            'user_id' => $author->id,
            'status' => QaThreadStatus::Open->value,
        ]);
    }
}
