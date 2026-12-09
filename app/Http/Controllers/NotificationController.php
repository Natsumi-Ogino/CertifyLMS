<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate(['tab' => ['nullable', 'in:all,unread']]);
        $tab = $validated['tab'] ?? 'all';
        $user = $request->user();
        $query = $tab === 'unread' ? $user->unreadNotifications() : $user->notifications();

        return view('notifications.index', [
            'notifications' => $query->paginate(20)->withQueryString(),
            'unreadCount' => $user->unreadNotifications()->count(),
            'tab' => $tab,
        ]);
    }

    public function show(Request $request, string $notification): View
    {
        $record = $this->findForUser($request, $notification);
        $record->markAsRead();

        return view('notifications.show', ['notification' => $record]);
    }

    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        $record = $this->findForUser($request, $notification);
        $record->markAsRead();
        $data = is_array($record->data) ? $record->data : [];
        $fallback = route('notifications.show', $record);
        $destination = is_string($data['url'] ?? null) ? $data['url'] : $fallback;
        if ($destination !== url('/') && ! str_starts_with($destination, url('/').'/')) {
            $destination = $fallback;
        }

        return redirect()->to($destination);
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'すべての通知を既読にしました。');
    }

    private function findForUser(Request $request, string $notification): DatabaseNotification
    {
        return $request->user()->notifications()->findOrFail($notification);
    }
}
