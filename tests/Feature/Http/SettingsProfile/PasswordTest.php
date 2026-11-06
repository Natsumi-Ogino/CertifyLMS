<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Models\User;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_update_password(): void
    {
        $this->put('/settings/password', [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect('/login');
    }

    public function test_all_roles_and_graduated_student_can_update_password_and_remain_authenticated(): void
    {
        Event::fake([OtherDeviceLogout::class]);

        $users = [
            User::factory()->student()->create([
                'password' => Hash::make('old-password'),
            ]),
            User::factory()->coach()->create([
                'password' => Hash::make('old-password'),
            ]),
            User::factory()->admin()->create([
                'password' => Hash::make('old-password'),
            ]),
            User::factory()->student()->graduated()->create([
                'password' => Hash::make('old-password'),
            ]),
        ];

        foreach ($users as $user) {
            $this->flushSession();

            $this->actingAs($user)
                ->put('/settings/password', [
                    'current_password' => 'old-password',
                    'password' => 'new-password',
                    'password_confirmation' => 'new-password',
                ])
                ->assertRedirect('/settings/profile?tab=password')
                ->assertSessionHas('success');

            $this->assertTrue(
                Hash::check('new-password', (string) $user->fresh()->password),
            );
            $this->assertAuthenticatedAs($user);
        }

        Event::assertDispatchedTimes(OtherDeviceLogout::class, 4);
    }

    public function test_session_with_old_password_hash_is_logged_out(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
        ]);

        $oldPasswordHash = (string) $user->password;

        $user->forceFill([
            'password' => Hash::make('new-password'),
        ])->save();

        $this->actingAs($user)
            ->withSession(['password_hash_web' => $oldPasswordHash])
            ->get('/dashboard')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_current_password_must_be_correct(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
        ]);

        $this->actingAs($user)
            ->from('/settings/profile?tab=password')
            ->put('/settings/password', [
                'current_password' => 'incorrect-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertRedirect('/settings/profile?tab=password')
            ->assertSessionHasErrors(
                ['current_password'],
                null,
                'updatePassword',
            );

        $this->assertTrue(
            Hash::check('old-password', (string) $user->fresh()->password),
        );
    }

    public function test_new_password_must_be_confirmed(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
        ]);

        $this->actingAs($user)
            ->from('/settings/profile?tab=password')
            ->put('/settings/password', [
                'current_password' => 'old-password',
                'password' => 'new-password',
                'password_confirmation' => 'different-password',
            ])
            ->assertRedirect('/settings/profile?tab=password')
            ->assertSessionHasErrors(
                ['password'],
                null,
                'updatePassword',
            );

        $this->assertTrue(
            Hash::check('old-password', (string) $user->fresh()->password),
        );
    }

    public function test_new_password_must_have_at_least_eight_characters(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
        ]);

        $this->actingAs($user)
            ->from('/settings/profile?tab=password')
            ->put('/settings/password', [
                'current_password' => 'old-password',
                'password' => 'short',
                'password_confirmation' => 'short',
            ])
            ->assertRedirect('/settings/profile?tab=password')
            ->assertSessionHasErrors(
                ['password'],
                null,
                'updatePassword',
            );

        $this->assertTrue(
            Hash::check('old-password', (string) $user->fresh()->password),
        );
    }
}
