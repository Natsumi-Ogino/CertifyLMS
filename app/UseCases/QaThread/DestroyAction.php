<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class DestroyAction
{
    public function __invoke(QaThread $thread, bool $isAdmin): void
    {
        DB::transaction(function () use ($thread, $isAdmin): void {
            $locked = QaThread::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();

            if (! $isAdmin && $locked->replies()->exists()) {
                throw new AuthorizationException('回答済みの質問は削除できません。');
            }

            $locked->delete();
        });
    }
}
