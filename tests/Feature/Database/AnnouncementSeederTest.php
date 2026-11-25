<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\AnnouncementTargetType;
use App\Models\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_three_target_types_and_recipient_notifications(): void
    {
        $this->seed();

        $this->assertDatabaseCount('announcements', 3);
        foreach (AnnouncementTargetType::cases() as $targetType) {
            $this->assertDatabaseHas('announcements', ['target_type' => $targetType->value]);
        }

        $announcements = Announcement::query()->get();
        $this->assertTrue($announcements->every(
            fn (Announcement $announcement): bool => $announcement->dispatched_count > 0,
        ));
        $this->assertDatabaseHas('notifications', [
            'type' => 'App\\Notifications\\AdminAnnouncementNotification',
        ]);
    }
}
