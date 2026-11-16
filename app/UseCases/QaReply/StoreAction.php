<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StoreAction
{
    /** @param array{body: string} $validated */
    public function __invoke(User $author, QaThread $thread, array $validated): QaReply
    {
        return DB::transaction(function () use ($author, $thread, $validated): QaReply {
            $reply = QaReply::create([
                'qa_thread_id' => $thread->id,
                'user_id' => $author->id,
                'body' => $validated['body'],
            ]);

            $thread->touch();

            return $reply;
        });
    }
}
