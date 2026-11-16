<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class IndexAction
{
    /** @param array{status?: string, certification_id?: string, keyword?: string} $filters */
    public function __invoke(User $viewer, array $filters): LengthAwarePaginator
    {
        $query = QaThread::query()
            ->with(['user', 'certification'])
            ->withCount('replies');

        if ($viewer->role !== UserRole::Admin) {
            $query->whereHas(
                'certification',
                fn ($certifications) => $certifications->where('status', CertificationStatus::Published->value),
            );
        }

        if (($filters['status'] ?? null) === 'unresolved') {
            $query->where('status', QaThreadStatus::Open->value);
        }

        if (($filters['status'] ?? null) === 'resolved') {
            $query->where('status', QaThreadStatus::Resolved->value);
        }

        if (! empty($filters['certification_id'])) {
            $query->where('certification_id', $filters['certification_id']);
        }

        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(fn ($questions) => $questions
                ->where('title', 'like', '%'.$keyword.'%')
                ->orWhere('body', 'like', '%'.$keyword.'%'));
        }

        return $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }
}
