<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Fortify\UpdateUserPassword;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class PasswordController extends Controller
{
    public function update(
        Request $request,
        UpdateUserPassword $action,
    ): RedirectResponse {
        $input = $request->only([
            'current_password',
            'password',
            'password_confirmation',
        ]);

        $action->update($request->user(), $input);

        Auth::logoutOtherDevices((string) $request->input('password'));

        return redirect()
            ->route('settings.profile.edit', ['tab' => 'password'])
            ->with('success', 'パスワードを変更しました。');
    }
}
