<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\MentoringSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MentoringSeederGoogleCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_prepares_connected_and_unconnected_coaches_without_real_credentials(): void
    {
        $connectedCoach = User::factory()->coach()->create([
            'email' => 'coach@certify-lms.test',
        ]);
        $unconnectedCoach = User::factory()->coach()->create([
            'email' => 'coach2@certify-lms.test',
        ]);

        $this->seed(MentoringSeeder::class);

        $this->assertDatabaseHas('google_calendar_credentials', [
            'user_id' => $connectedCoach->id,
            'access_token' => 'local-demo-access-token-not-for-google-api',
            'refresh_token' => 'local-demo-refresh-token-not-for-google-api',
            'calendar_id' => 'primary',
        ]);
        $this->assertDatabaseMissing('google_calendar_credentials', [
            'user_id' => $unconnectedCoach->id,
        ]);
    }
}
