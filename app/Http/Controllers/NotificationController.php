<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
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

    public function feed(Request $request): JsonResponse
    {
        $validated = $request->validate(['tab' => ['nullable', 'in:all,unread']]);
        $user = $request->user();
        $query = ($validated['tab'] ?? 'all') === 'unread'
            ? $user->unreadNotifications()
            : $user->notifications();

        $notifications = $query->limit(10)->get()->map(function (DatabaseNotification $notification): array {
            $data = is_array($notification->data) ? $notification->data : [];

            return [
                'id' => $notification->id,
                'title' => $data['title'] ?? '通知',
                'message' => $data['message'] ?? ($data['body_preview'] ?? ''),
                'url' => route('notifications.markAsRead', $notification),
                'created_at' => $notification->created_at?->diffForHumans() ?? '',
                'is_unread' => $notification->read_at === null,
            ];
        });

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    public function show(Request $request, string $notification): View
    {
        $record = $this->findForUser($request, $notification);
        $record->markAsRead();

        return view('notifications.show', ['notification' => $record]);
    }

    public function markAsRead(Request $request, string $notification): RedirectResponse|JsonResponse
    {
        $record = $this->findForUser($request, $notification);
        $record->markAsRead();
        $data = is_array($record->data) ? $record->data : [];
        $fallback = route('notifications.show', $record);
        $destination = is_string($data['url'] ?? null) ? $data['url'] : $fallback;
        if ($destination !== url('/') && ! str_starts_with($destination, url('/').'/')) {
            $destination = $fallback;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'redirect_url' => $destination,
                'unread_count' => $request->user()->unreadNotifications()->count(),
            ]);
        }

        return redirect()->to($destination);
    }

    public function markAllAsRead(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        if ($request->expectsJson()) {
            return response()->json(['unread_count' => 0]);
        }

        return back()->with('success', 'すべての通知を既読にしました。');
    }

    private function findForUser(Request $request, string $notification): DatabaseNotification
    {
        return $request->user()->notifications()->findOrFail($notification);
    }
}
