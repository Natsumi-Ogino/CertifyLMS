<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

final class NotificationController extends Controller
{
    private const FEED_LIMIT = 20;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tab' => ['nullable', 'in:all,unread'],
        ]);

        $user = $request->user();
        $query = ($validated['tab'] ?? 'all') === 'unread'
            ? $user->unreadNotifications()
            : $user->notifications();

        $notifications = $query
            ->latest()
            ->limit(self::FEED_LIMIT)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => $this->formatNotification($notification));

        return response()
            ->json([
                'notifications' => $notifications,
                'unread_count' => $user->unreadNotifications()->count(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $record = $this->findForUser($request, $notification);
        $record->markAsRead();

        return response()->json([
            'redirect_url' => $this->safeDestination($record),
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }

    /** @return array<string, bool|string> */
    private function formatNotification(DatabaseNotification $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => $notification->id,
            'title' => is_string($data['title'] ?? null) ? $data['title'] : '通知',
            'message' => $this->messageFrom($data),
            'read_url' => route('api.v1.notifications.read', $notification),
            'created_at' => $notification->created_at?->diffForHumans() ?? '',
            'is_unread' => $notification->read_at === null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function messageFrom(array $data): string
    {
        foreach (['message', 'body_preview', 'body'] as $key) {
            if (is_string($data[$key] ?? null)) {
                return Str::limit($data[$key], 100, '…');
            }
        }

        return '';
    }

    private function findForUser(Request $request, string $notification): DatabaseNotification
    {
        return $request->user()->notifications()->findOrFail($notification);
    }

    private function safeDestination(DatabaseNotification $notification): string
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $fallback = route('notifications.show', $notification);
        $destination = $data['url'] ?? null;

        if (! is_string($destination)) {
            return $fallback;
        }

        $applicationUrl = url('/');

        return $destination === $applicationUrl || str_starts_with($destination, $applicationUrl.'/')
            ? $destination
            : $fallback;
    }
}
