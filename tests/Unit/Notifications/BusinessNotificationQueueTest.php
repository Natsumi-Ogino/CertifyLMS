<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Notifications\BusinessNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\TestCase;

class BusinessNotificationQueueTest extends TestCase
{
    public function test_business_notifications_use_queue_with_staged_retries(): void
    {
        $notification = new QueueTestNotification;

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(3, $notification->tries);
        $this->assertSame([10, 60, 300], $notification->backoff());
    }

    public function test_database_queue_dispatches_after_commit(): void
    {
        $this->assertTrue(config('queue.connections.database.after_commit'));
    }
}

final class QueueTestNotification extends BusinessNotification
{
    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['title' => 'キューテスト通知'];
    }
}
