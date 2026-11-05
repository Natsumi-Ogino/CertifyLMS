<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_upload_avatar(): void
    {
        Storage::fake('public');

        $this->post('/settings/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.png'),
        ])->assertRedirect('/login');
    }

    public function test_all_roles_and_graduated_student_can_upload_avatar(): void
    {
        Storage::fake('public');

        $users = [
            User::factory()->student()->create(),
            User::factory()->coach()->create(),
            User::factory()->admin()->create(),
            User::factory()->student()->graduated()->create(),
        ];

        foreach ($users as $index => $user) {
            $originalName = "avatar-{$index}.png";

            $this->actingAs($user)
                ->post('/settings/avatar', [
                    'avatar' => UploadedFile::fake()->image($originalName, 200, 200),
                ])
                ->assertRedirect('/settings/profile')
                ->assertSessionHas('success');

            $user->refresh();

            $this->assertNotNull($user->avatar_url);

            $path = $this->avatarPath($user);

            $this->assertTrue(Str::startsWith($path, 'avatars/'));
            $this->assertStringNotContainsString($originalName, $path);
            $this->publicDisk()->assertExists($path);
        }
    }

    public function test_uploading_new_avatar_deletes_previous_avatar(): void
    {
        Storage::fake('public');
        $this->publicDisk()->put('avatars/previous.png', 'previous-image');

        $user = User::factory()->create([
            'avatar_url' => $this->publicDisk()->url('avatars/previous.png'),
        ]);

        $this->actingAs($user)
            ->post('/settings/avatar', [
                'avatar' => UploadedFile::fake()->image('new-avatar.jpg', 200, 200),
            ])
            ->assertRedirect('/settings/profile')
            ->assertSessionHas('success');

        $user->refresh();

        $this->publicDisk()->assertMissing('avatars/previous.png');
        $this->publicDisk()->assertExists($this->avatarPath($user));
    }

    public function test_avatar_must_be_supported_image_within_two_megabytes(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/settings/profile')
            ->post('/settings/avatar', [
                'avatar' => UploadedFile::fake()->create(
                    'avatar.svg',
                    100,
                    'image/svg+xml',
                ),
            ])
            ->assertRedirect('/settings/profile')
            ->assertSessionHasErrors('avatar');

        $this->actingAs($user)
            ->from('/settings/profile')
            ->post('/settings/avatar', [
                'avatar' => UploadedFile::fake()->create(
                    'large.png',
                    2049,
                    'image/png',
                ),
            ])
            ->assertRedirect('/settings/profile')
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_url);
        $this->publicDisk()->assertDirectoryEmpty('avatars');
    }

    public function test_user_can_delete_own_avatar(): void
    {
        Storage::fake('public');
        $this->publicDisk()->put('avatars/current.png', 'current-image');

        $user = User::factory()->create([
            'avatar_url' => $this->publicDisk()->url('avatars/current.png'),
        ]);

        $this->actingAs($user)
            ->delete('/settings/avatar')
            ->assertRedirect('/settings/profile')
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->avatar_url);
        $this->publicDisk()->assertMissing('avatars/current.png');
    }

    public function test_deleting_avatar_does_not_delete_file_outside_avatar_directory(): void
    {
        Storage::fake('public');
        $this->publicDisk()->put('protected/keep.png', 'protected-file');

        $user = User::factory()->create([
            'avatar_url' => $this->publicDisk()->url('protected/keep.png'),
        ]);

        $this->actingAs($user)
            ->delete('/settings/avatar')
            ->assertRedirect('/settings/profile')
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->avatar_url);
        $this->publicDisk()->assertExists('protected/keep.png');
    }

    private function publicDisk(): FilesystemAdapter
    {
        return Storage::disk('public');
    }

    private function avatarPath(User $user): string
    {
        $avatarUrl = (string) $user->avatar_url;
        $urlPath = (string) parse_url($avatarUrl, PHP_URL_PATH);

        return Str::after($urlPath, '/storage/');
    }
}
