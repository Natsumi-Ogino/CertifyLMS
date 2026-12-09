<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Models\GoogleCalendarCredential;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use App\Services\GoogleCalendar\GoogleOAuthToken;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('external-api')]
class GoogleCalendarControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get(route('settings.google-calendar.redirect'))
            ->assertRedirect(route('login'));
    }

    public function test_student_and_admin_cannot_access_google_calendar_routes(): void
    {
        foreach ([User::factory()->student()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)
                ->get(route('settings.google-calendar.redirect'))
                ->assertForbidden();
        }
    }

    public function test_coach_can_start_oauth_with_a_one_time_state(): void
    {
        $coach = User::factory()->coach()->create();
        $capturedState = null;
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('authorizationUrl')
            ->once()
            ->with(Mockery::on(function (string $state) use (&$capturedState): bool {
                $capturedState = $state;

                return strlen($state) === 64;
            }))
            ->andReturn('https://accounts.google.com/o/oauth2/auth?state=test');
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $response = $this->actingAs($coach)->get(route('settings.google-calendar.redirect'));

        $response->assertRedirect('https://accounts.google.com/o/oauth2/auth?state=test');
        $response->assertSessionHas(
            'google_calendar_oauth_state_hash',
            hash('sha256', (string) $capturedState),
        );
    }

    public function test_callback_rejects_mismatched_state_without_saving_tokens(): void
    {
        $coach = User::factory()->coach()->create();

        $this->actingAs($coach)
            ->withSession(['google_calendar_oauth_state_hash' => hash('sha256', 'expected-state')])
            ->get(route('settings.google-calendar.callback', [
                'state' => 'wrong-state',
                'code' => 'authorization-code',
            ]))
            ->assertForbidden();

        $this->assertDatabaseCount('google_calendar_credentials', 0);
    }

    public function test_callback_saves_tokens_for_authenticated_coach(): void
    {
        $coach = User::factory()->coach()->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('exchangeAuthorizationCode')
            ->once()
            ->with('authorization-code')
            ->andReturn(new GoogleOAuthToken(
                'access-token',
                'refresh-token',
                CarbonImmutable::now()->addHour(),
            ));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $response = $this->actingAs($coach)
            ->withSession(['google_calendar_oauth_state_hash' => hash('sha256', 'valid-state')])
            ->get(route('settings.google-calendar.callback', [
                'state' => 'valid-state',
                'code' => 'authorization-code',
            ]));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('success', 'Googleカレンダーと連携しました。');
        $response->assertSessionMissing('google_calendar_oauth_state_hash');
        $this->assertDatabaseHas('google_calendar_credentials', [
            'user_id' => $coach->id,
            'calendar_id' => 'primary',
        ]);
    }

    public function test_callback_handles_google_denial_without_saving_tokens(): void
    {
        $coach = User::factory()->coach()->create();

        $response = $this->actingAs($coach)
            ->withSession(['google_calendar_oauth_state_hash' => hash('sha256', 'valid-state')])
            ->get(route('settings.google-calendar.callback', [
                'state' => 'valid-state',
                'error' => 'access_denied',
            ]));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('error', 'Googleカレンダー連携がキャンセルされました。');
        $this->assertDatabaseCount('google_calendar_credentials', 0);
    }

    public function test_coach_can_disconnect_even_when_google_revoke_fails(): void
    {
        $coach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('revoke')->once()->andThrow(new \RuntimeException('failure'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $response = $this->actingAs($coach)
            ->delete(route('settings.google-calendar.destroy'));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('success', 'Googleカレンダー連携を解除しました。');
        $this->assertDatabaseMissing('google_calendar_credentials', ['id' => $credential->id]);
    }
}
