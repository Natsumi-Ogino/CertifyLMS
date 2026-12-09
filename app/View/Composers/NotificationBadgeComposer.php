<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Enums\UserRole;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * TopBar 通知ベルに表示する未読通知件数を集計する View Composer。通知件数の表示はベルに一本化する
 * (サイドバーの「通知」項目はバッジを持たない導線のみ)。
 *
 * 未認証時は 0 を返し、未読件数は実カウントを返す (99+ 表示は呼出側 Blade の責務)。
 * 認証チェックを早期実行し、Notifiable トレイトの `unreadNotifications()->count()` を 1 クエリで完結させる。
 *
 * 通知 API が未配線、または管理者の場合は DB を引かず 0 を返す。
 * TopBar ベル本体も同じ API ルートとロールで出し分けるため、対象外ユーザーには集計クエリを発行しない。
 */
final class NotificationBadgeComposer
{
    public function compose(View $view): void
    {
        if (! Route::has('api.v1.notifications.index')) {
            $view->with('notificationBadge', 0);

            return;
        }

        $user = auth()->user();
        $supportsPopover = $user !== null && in_array($user->role, [
            UserRole::Student,
            UserRole::Coach,
        ], true);
        $count = $supportsPopover ? $user->unreadNotifications()->count() : 0;

        $view->with('notificationBadge', $count);
    }
}
