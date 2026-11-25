<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\BusinessNotification;
use App\Services\BusinessNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class BusinessNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_student_receives_database_notification_when_mail_fails(): void
    {
        $recipient = User::factory()->student()->inProgress()->create();
        Log::shouldReceive('error')->once()->withArgs(
            fn (string $message, array $context): bool => $message === '業務通知メールの送信に失敗しました。'
                && $context['recipient_id'] === $recipient->id
                && $context['exception'] instanceof RuntimeException
        );

        $sent = app(BusinessNotificationService::class)->send($recipient, new FailingMailNotification);

        $this->assertFalse($sent);
        $this->assertSame(1, $recipient->notifications()->count());
        $this->assertSame('テスト通知', $recipient->notifications()->first()->data['title']);
    }

    public function test_graduated_user_does_not_receive_new_business_notification(): void
    {
        $recipient = User::factory()->student()->graduated()->create();

        $sent = app(BusinessNotificationService::class)->send($recipient, new FailingMailNotification);

        $this->assertNull($sent);
        $this->assertSame(0, $recipient->notifications()->count());
    }

    public function test_admin_does_not_receive_business_notification(): void
    {
        $recipient = User::factory()->admin()->inProgress()->create();

        $sent = app(BusinessNotificationService::class)->send($recipient, new FailingMailNotification);

        $this->assertNull($sent);
        $this->assertSame(0, $recipient->notifications()->count());
    }
}

final class FailingMailNotification extends BusinessNotification
{
    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['title' => 'テスト通知'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        throw new RuntimeException('メール送信失敗');
    }
}
