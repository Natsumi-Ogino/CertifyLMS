<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\GoogleCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class GoogleCalendarController extends Controller
{
    private const SESSION_STATE_HASH = 'google_calendar_oauth_state_hash';

    public function redirect(Request $request, GoogleCalendarService $calendar): RedirectResponse
    {
        $state = Str::random(64);
        $request->session()->put(self::SESSION_STATE_HASH, hash('sha256', $state));

        try {
            return redirect()->away($calendar->authorizationUrl($state));
        } catch (Throwable $exception) {
            $request->session()->forget(self::SESSION_STATE_HASH);
            $this->logOAuthFailure('redirect', $request, $exception);

            return redirect()
                ->route('settings.availability.index')
                ->with('error', 'Googleカレンダー連携を開始できませんでした。設定を確認してください。');
        }
    }

    public function callback(Request $request, GoogleCalendarService $calendar): RedirectResponse
    {
        $expectedHash = $request->session()->pull(self::SESSION_STATE_HASH);
        $state = $request->query('state');

        abort_unless(
            is_string($expectedHash)
            && is_string($state)
            && hash_equals($expectedHash, hash('sha256', $state)),
            403,
        );

        if ($request->filled('error')) {
            return redirect()
                ->route('settings.availability.index')
                ->with('error', 'Googleカレンダー連携がキャンセルされました。');
        }

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return redirect()
                ->route('settings.availability.index')
                ->with('error', 'Googleカレンダー連携の認可コードを確認できませんでした。');
        }

        try {
            $calendar->connect($request->user(), $code);
        } catch (Throwable $exception) {
            $this->logOAuthFailure('callback', $request, $exception);

            return redirect()
                ->route('settings.availability.index')
                ->with('error', 'Googleカレンダー連携に失敗しました。もう一度お試しください。');
        }

        return redirect()
            ->route('settings.availability.index')
            ->with('success', 'Googleカレンダーと連携しました。');
    }

    public function destroy(Request $request, GoogleCalendarService $calendar): RedirectResponse
    {
        $calendar->disconnect($request->user());

        return redirect()
            ->route('settings.availability.index')
            ->with('success', 'Googleカレンダー連携を解除しました。');
    }

    private function logOAuthFailure(string $operation, Request $request, Throwable $exception): void
    {
        Log::warning('GoogleカレンダーOAuth処理に失敗しました。', [
            'operation' => $operation,
            'coach_id' => $request->user()?->id,
            'exception_class' => $exception::class,
        ]);
    }
}
