<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\GoogleCalendarCredential;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GoogleCalendarCredential> */
class GoogleCalendarCredentialFactory extends Factory
{
    protected $model = GoogleCalendarCredential::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->coach(),
            'access_token' => 'local-demo-access-token',
            'refresh_token' => 'local-demo-refresh-token',
            'token_expires_at' => now()->addHour(),
            'calendar_id' => 'primary',
            'connected_at' => now(),
        ];
    }

    public function forCoach(User $coach): static
    {
        return $this->state(fn () => ['user_id' => $coach->id]);
    }
}
