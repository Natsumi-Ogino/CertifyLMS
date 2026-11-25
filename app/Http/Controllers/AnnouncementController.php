<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Announcement\StoreRequest;
use App\Models\Announcement;
use App\UseCases\Announcement\CreateAction;
use App\UseCases\Announcement\IndexAction;
use App\UseCases\Announcement\ShowAction;
use App\UseCases\Announcement\StoreAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(IndexAction $action): View
    {
        $this->authorize('viewAny', Announcement::class);

        return view('announcement.management.index', [
            'announcements' => $action(),
        ]);
    }

    public function create(CreateAction $action): View
    {
        $this->authorize('create', Announcement::class);

        return view('announcement.management.create', $action());
    }

    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $result = $action($request->user(), $request->validated());
        $redirect = redirect()->route('admin.announcements.show', $result->announcement);

        if ($result->hasFailures) {
            return $redirect->with(
                'error',
                '一部の配信に失敗しました。配信履歴とログを確認し、必要に応じて新規配信してください。',
            );
        }

        return $redirect->with('success', 'お知らせを配信しました。');
    }

    public function show(Announcement $announcement, ShowAction $action): View
    {
        $this->authorize('view', $announcement);

        return view('announcement.management.show', [
            'announcement' => $action($announcement),
        ]);
    }
}
