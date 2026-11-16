<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ChangeStatusAction
{
    public function __invoke(QaThread $thread, User $actor, QaThreadStatus $status): void
    {
        DB::transaction(function () use ($thread, $actor, $status): void {
            $locked = QaThread::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'status' => $status->value,
                'resolved_by_user_id' => $status === QaThreadStatus::Resolved ? $actor->id : null,
                'resolved_at' => $status === QaThreadStatus::Resolved ? now() : null,
            ]);
        });
    }
}
