<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_sanctum_csrf_cookie_endpoint_is_available(): void
    {
        $this->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    public function test_notification_json_endpoints_exist_only_under_api_routes(): void
    {
        $this->assertTrue(Route::has('api.v1.notifications.index'));
        $this->assertTrue(Route::has('api.v1.notifications.read'));
        $this->assertTrue(Route::has('api.v1.notifications.readAll'));
        $this->assertFalse(Route::has('notifications.feed'));
    }

    public function test_guest_is_unauthenticated_and_admin_is_forbidden(): void
    {
        $this->getJson(route('api.v1.notifications.index'))->assertUnauthorized();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson(route('api.v1.notifications.index'))
            ->assertForbidden();
    }

    public function test_student_receives_only_latest_twenty_own_notifications_in_newest_first_order(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $ids = [];

        foreach (range(1, 22) as $minutesAgo) {
            $ids[] = $this->createNotification(
                $student,
                '通知'.$minutesAgo,
                createdAt: now()->subMinutes($minutesAgo),
            );
        }
        $otherId = $this->createNotification($other, '他人の通知', createdAt: now());

        $response = $this->actingAs($student)
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(20, 'notifications')
            ->assertJsonMissing(['id' => $otherId]);

        $this->assertSame(array_slice($ids, 0, 20), $response->json('notifications.*.id'));
    }

    public function test_unread_tab_returns_only_latest_twenty_unread_notifications(): void
    {
        $coach = User::factory()->coach()->create();
        $this->createNotification($coach, '既読通知', readAt: now(), createdAt: now());

        foreach (range(1, 21) as $minutesAgo) {
            $this->createNotification(
                $coach,
                '未読通知'.$minutesAgo,
                createdAt: now()->subMinutes($minutesAgo),
            );
        }

        $this->actingAs($coach)
            ->getJson(route('api.v1.notifications.index', ['tab' => 'unread']))
            ->assertOk()
            ->assertJsonCount(20, 'notifications')
            ->assertJsonPath('unread_count', 21)
            ->assertJsonMissing(['title' => '既読通知']);
    }

    public function test_invalid_tab_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)
            ->getJson(route('api.v1.notifications.index', ['tab' => 'invalid']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tab');
    }

    public function test_user_can_mark_own_notification_as_read(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $destination = route('notifications.index');
        $notification = $this->createNotification($student, '対象通知', url: $destination);

        $this->actingAs($student)
            ->postJson(route('api.v1.notifications.read', $notification))
            ->assertOk()
            ->assertJsonPath('redirect_url', $destination)
            ->assertJsonPath('unread_count', 0);

        $this->assertDatabaseMissing('notifications', [
            'id' => $notification,
            'read_at' => null,
        ]);
    }

    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($owner, '所有者限定');

        $this->actingAs($other)
            ->postJson(route('api.v1.notifications.read', $notification))
            ->assertNotFound();

        $this->assertDatabaseHas('notifications', [
            'id' => $notification,
            'read_at' => null,
        ]);
    }

    public function test_external_destination_is_replaced_with_safe_notification_detail_url(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification(
            $student,
            '改ざん通知',
            url: 'https://example.net/phishing',
        );

        $this->actingAs($student)
            ->postJson(route('api.v1.notifications.read', $notification))
            ->assertOk()
            ->assertJsonPath('redirect_url', route('notifications.show', $notification));
    }

    public function test_user_can_mark_all_own_notifications_as_read_without_changing_other_users_notifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $this->createNotification($student, '通知1');
        $this->createNotification($student, '通知2');
        $otherNotification = $this->createNotification($other, '他人の通知');

        $this->actingAs($student)
            ->postJson(route('api.v1.notifications.readAll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertSame(0, $student->unreadNotifications()->count());
        $this->assertDatabaseHas('notifications', [
            'id' => $otherNotification,
            'read_at' => null,
        ]);
    }

    private function createNotification(
        User $user,
        string $title,
        mixed $readAt = null,
        ?string $url = null,
        ?Carbon $createdAt = null,
    ): string {
        $id = (string) Str::uuid();
        $timestamp = $createdAt ?? now();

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
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $id;
    }
}
