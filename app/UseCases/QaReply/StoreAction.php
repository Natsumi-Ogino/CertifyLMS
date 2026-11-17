<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\QaReplyReceivedNotification;
use App\Services\BusinessNotificationService;
use Illuminate\Support\Facades\DB;

final class StoreAction
{
    public function __construct(private readonly BusinessNotificationService $notifications) {}

    /** @param array{body: string} $validated */
    public function __invoke(User $author, QaThread $thread, array $validated): QaReply
    {
        $reply = DB::transaction(function () use ($author, $thread, $validated): QaReply {
            $reply = QaReply::create([
                'qa_thread_id' => $thread->id,
                'user_id' => $author->id,
                'body' => $validated['body'],
            ]);

            $thread->touch();

            return $reply;
        });

        $questionAuthor = $thread->user;
        if ($questionAuthor !== null && $questionAuthor->id !== $author->id) {
            $this->notifications->send(
                $questionAuthor,
                new QaReplyReceivedNotification($reply->load('thread')),
            );
        }

        return $reply;
    }
}
