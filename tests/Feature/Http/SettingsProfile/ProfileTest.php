<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_profile_settings(): void
    {
        $this->get('/settings/profile')
            ->assertRedirect('/login');
    }

    public function test_fortify_profile_update_route_is_disabled(): void
    {
        $student = User::factory()->student()->create([
            'name' => '変更前の氏名',
            'email' => 'student@example.com',
        ]);

        $this->actingAs($student)
            ->put('/user/profile-information', [
                'name' => '不正な更新後の氏名',
                'email' => 'changed@example.com',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'name' => '変更前の氏名',
            'email' => 'student@example.com',
        ]);
    }

    public function test_all_roles_and_graduated_student_can_view_profile_settings(): void
    {
        $users = [
            User::factory()->student()->create(),
            User::factory()->coach()->create(),
            User::factory()->admin()->create(),
            User::factory()->student()->graduated()->create(),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->get('/settings/profile')
                ->assertOk()
                ->assertViewIs('settings.profile')
                ->assertViewHas('user', fn (User $viewUser): bool => $viewUser->is($user));
        }
    }

    public function test_student_can_update_name_and_bio_without_changing_protected_fields(): void
    {
        $student = User::factory()->student()->create([
            'email' => 'student@example.com',
            'meeting_url' => null,
        ]);

        $this->actingAs($student)
            ->patch('/settings/profile', [
                'name' => '更新後の氏名',
                'bio' => '更新後の自己紹介です。',
                'email' => 'changed@example.com',
                'role' => UserRole::Admin->value,
                'status' => UserStatus::Withdrawn->value,
                'meeting_url' => 'https://example.com/unauthorized',
            ])
            ->assertRedirect('/settings/profile')
            ->assertSessionHas('success');

        $student->refresh();

        $this->assertSame('更新後の氏名', $student->name);
        $this->assertSame('更新後の自己紹介です。', $student->bio);
        $this->assertSame('student@example.com', $student->email);
        $this->assertSame(UserRole::Student, $student->role);
        $this->assertSame(UserStatus::InProgress, $student->status);
        $this->assertNull($student->meeting_url);
    }

    public function test_coach_can_update_meeting_url(): void
    {
        $coach = User::factory()->coach()->create();

        $this->actingAs($coach)
            ->patch('/settings/profile', [
                'name' => $coach->name,
                'bio' => 'コーチの自己紹介です。',
                'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            ])
            ->assertRedirect('/settings/profile')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $coach->id,
            'bio' => 'コーチの自己紹介です。',
            'meeting_url' => 'https://meet.google.com/abc-defg-hij',
        ]);
    }

    public function test_profile_fields_are_validated(): void
    {
        $coach = User::factory()->coach()->create([
            'name' => '変更前の氏名',
            'bio' => '変更前の自己紹介',
            'meeting_url' => 'https://example.com/original',
        ]);

        $this->actingAs($coach)
            ->from('/settings/profile')
            ->patch('/settings/profile', [
                'name' => str_repeat('あ', 51),
                'bio' => str_repeat('い', 1001),
                'meeting_url' => 'not-a-url',
            ])
            ->assertRedirect('/settings/profile')
            ->assertSessionHasErrors(['name', 'bio', 'meeting_url']);

        $this->assertDatabaseHas('users', [
            'id' => $coach->id,
            'name' => '変更前の氏名',
            'bio' => '変更前の自己紹介',
            'meeting_url' => 'https://example.com/original',
        ]);
    }
}
