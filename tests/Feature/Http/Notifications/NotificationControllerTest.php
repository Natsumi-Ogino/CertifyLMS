<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notifications;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_user_can_list_only_own_notifications_and_filter_unread(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $unreadId = $this->createNotification($user, '未読通知');
        $this->createNotification($user, '既読通知', now());
        $this->createNotification($other, '他人の通知');

        $this->actingAs($user)
            ->get(route('notifications.index', ['tab' => 'unread']))
            ->assertOk()
            ->assertSee('未読通知')
            ->assertDontSee('既読通知')
            ->assertDontSee('他人の通知');

        $this->assertDatabaseHas('notifications', ['id' => $unreadId, 'read_at' => null]);
    }

    public function test_user_can_mark_own_notification_as_read_and_is_redirected_to_target(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $destination = route('notifications.index');
        $id = $this->createNotification($user, '対象通知', null, $destination);

        $this->actingAs($user)
            ->post(route('notifications.markAsRead', $id))
            ->assertRedirect($destination);

        $this->assertDatabaseMissing('notifications', ['id' => $id, 'read_at' => null]);
    }

    public function test_user_cannot_view_or_mark_another_users_notification(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $id = $this->createNotification($owner, '所有者限定');

        $this->actingAs($other)->get(route('notifications.show', $id))->assertNotFound();
        $this->actingAs($other)->post(route('notifications.markAsRead', $id))->assertNotFound();
        $this->assertDatabaseHas('notifications', ['id' => $id, 'read_at' => null]);
    }

    public function test_external_notification_url_is_not_used_for_redirect(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $id = $this->createNotification($user, '改ざん通知', null, 'https://example.net/phishing');

        $this->actingAs($user)
            ->post(route('notifications.markAsRead', $id))
            ->assertRedirect(route('notifications.show', $id));
    }

    public function test_user_can_mark_all_own_notifications_as_read(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $this->createNotification($user, '通知1');
        $this->createNotification($user, '通知2');
        $otherId = $this->createNotification($other, '他人の通知');

        $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'))
            ->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertDatabaseHas('notifications', ['id' => $otherId, 'read_at' => null]);
    }

    public function test_graduated_user_can_view_past_notifications(): void
    {
        $user = User::factory()->student()->graduated()->create();
        $this->createNotification($user, '修了前に受信した通知', now());

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('修了前に受信した通知');
    }

    private function createNotification(
        User $user,
        string $title,
        mixed $readAt = null,
        ?string $url = null,
    ): string {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'Tests\\Notification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode([
                'title' => $title,
                'message' => 'テスト本文',
                'url' => $url ?? route('notifications.index'),
            ], JSON_THROW_ON_ERROR),
            'read_at' => $readAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
