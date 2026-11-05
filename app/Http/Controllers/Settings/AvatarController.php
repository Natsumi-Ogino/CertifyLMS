<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreAvatarRequest;
use App\UseCases\Settings\DestroyAvatarAction;
use App\UseCases\Settings\StoreAvatarAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final class AvatarController extends Controller
{
    public function store(
        StoreAvatarRequest $request,
        StoreAvatarAction $action,
    ): RedirectResponse {
        $avatar = $request->file('avatar');

        if (! $avatar instanceof UploadedFile) {
            abort(422);
        }

        $action($request->user(), $avatar);

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'アイコン画像を更新しました。');
    }

    public function destroy(
        Request $request,
        DestroyAvatarAction $action,
    ): RedirectResponse {
        $action($request->user());

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'アイコン画像を削除しました。');
    }
}
