<?php

declare(strict_types=1);

namespace Tests\Feature\View;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NotificationPopoverVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_and_coach_can_see_notification_popover(): void
    {
        foreach ([
            User::factory()->student()->inProgress()->create(),
            User::factory()->coach()->create(),
        ] as $user) {
            $this->actingAs($user);

            $html = view('layouts._partials.topbar', ['notificationBadge' => 0])->render();

            $this->assertStringContainsString('data-notification-popover-root', $html);
            $this->assertStringContainsString(route('api.v1.notifications.index'), $html);
        }
    }

    public function test_admin_cannot_see_notification_popover(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $html = view('layouts._partials.topbar', ['notificationBadge' => 0])->render();

        $this->assertStringNotContainsString('data-notification-popover-root', $html);
    }
}
