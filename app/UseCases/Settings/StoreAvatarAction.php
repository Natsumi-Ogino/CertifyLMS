<?php

declare(strict_types=1);

namespace App\UseCases\Settings;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class StoreAvatarAction
{
    public function __invoke(User $user, UploadedFile $avatar): void
    {
        $extension = match ($avatar->getMimeType()) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => throw new UnexpectedValueException('Unsupported avatar MIME type.'),
        };

        $filename = Str::ulid().".{$extension}";
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $newPath = $disk->putFileAs('avatars', $avatar, $filename);

        if ($newPath === false) {
            throw new RuntimeException('Failed to store avatar.');
        }

        try {
            $oldUrl = DB::transaction(function () use ($user, $disk, $newPath): ?string {
                $lockedUser = User::query()
                    ->lockForUpdate()
                    ->findOrFail($user->id);

                $oldUrl = $lockedUser->avatar_url;

                $lockedUser->forceFill([
                    'avatar_url' => $disk->url($newPath),
                ])->save();

                return $oldUrl;
            });
        } catch (Throwable $exception) {
            $disk->delete($newPath);

            throw $exception;
        }

        $oldPath = $this->managedAvatarPath($oldUrl, $disk);

        if ($oldPath !== null && $oldPath !== $newPath) {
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
