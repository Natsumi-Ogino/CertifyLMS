<?php

declare(strict_types=1);

namespace App\UseCases\Settings;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DestroyAvatarAction
{
    public function __invoke(User $user): void
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        $oldUrl = DB::transaction(function () use ($user): ?string {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $oldUrl = $lockedUser->avatar_url;

            $lockedUser->forceFill([
                'avatar_url' => null,
            ])->save();

            return $oldUrl;
        });

        $oldPath = $this->managedAvatarPath($oldUrl, $disk);

        if ($oldPath !== null) {
            $disk->delete($oldPath);
        }
    }

    private function managedAvatarPath(
        ?string $avatarUrl,
        FilesystemAdapter $disk,
    ): ?string {
        if ($avatarUrl === null || $avatarUrl === '') {
            return null;
        }

        $urlPrefix = rtrim($disk->url(''), '/').'/';

        if (! Str::startsWith($avatarUrl, $urlPrefix)) {
            return null;
        }

        $path = Str::after($avatarUrl, $urlPrefix);

        if (
            Str::contains($path, '..')
            || preg_match(
                '/\Aavatars\/[A-Za-z0-9._-]+\.(?:png|jpe?g|webp)\z/i',
                $path,
            ) !== 1
        ) {
            return null;
        }

        return $path;
    }
}
