<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\ChatMember;
use App\Models\ChatRoom;
use App\Models\QaThread;
use App\Models\User;
use App\UseCases\Chat\StoreMessageAction;
use App\UseCases\QaReply\StoreAction as StoreReplyAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BusinessNotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_notifies_active_members_except_sender(): void
    {
        Mail::fake();
        $sender = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $graduatedCoach = User::factory()->coach()->graduated()->create();
        $room = ChatRoom::factory()->create();
        foreach ([$sender, $coach, $graduatedCoach] as $user) {
            ChatMember::factory()->for($room)->for($user)->create();
        }

        app(StoreMessageAction::class)($sender, $room, ['body' => '通知確認メッセージ']);

        $this->assertSame(0, $sender->notifications()->count());
        $this->assertSame(1, $coach->notifications()->count());
        $this->assertSame(0, $graduatedCoach->notifications()->count());
        $this->assertSame(
            'chat_message_received',
            $coach->notifications()->first()->data['notification_type'],
        );
    }

    public function test_qa_reply_notifies_only_question_author_and_not_self_reply(): void
    {
        Mail::fake();
        $questionAuthor = User::factory()->student()->inProgress()->create();
        $answerer = User::factory()->coach()->inProgress()->create();
        $thread = QaThread::factory()->for($questionAuthor)->create();

        app(StoreReplyAction::class)($answerer, $thread, ['body' => '回答です']);

        $this->assertSame(1, $questionAuthor->notifications()->count());
        $this->assertSame(0, $answerer->notifications()->count());
        $this->assertSame(
            'qa_reply_received',
            $questionAuthor->notifications()->first()->data['notification_type'],
        );

        app(StoreReplyAction::class)($questionAuthor, $thread, ['body' => '自己回答です']);

        $this->assertSame(1, $questionAuthor->notifications()->count());
    }
}
