<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 管理者向けの重い Enrollment 集計をキャッシュ経由で提供する Service。
 */
final class CachedEnrollmentStatsService
{
    public function __construct(
        private readonly EnrollmentStatsService $stats,
    ) {}

    /**
     * @return array{learning_count: int, passed_count: int, failed_count: int, total: int, by_certification: array<int, array{certification_id: string, certification_name: string, learning: int, passed: int, failed: int, total: int}>}
     */
    public function adminKpi(): array
    {
        return Cache::remember(
            config('dashboard.admin_kpi_cache_key'),
            config('dashboard.admin_cache_ttl_seconds'),
            fn (): array => $this->stats->adminKpi(),
        );
    }

    /**
     * @return Collection<int, array{certification_id: string, certification_name: string, learning: int, passed: int, failed: int, total: int, completion_rate: float}>
     */
    public function completionRateByCertification(): Collection
    {
        return Cache::remember(
            config('dashboard.admin_completion_rate_cache_key'),
            config('dashboard.admin_cache_ttl_seconds'),
            fn (): Collection => $this->stats->completionRateByCertification(),
        );
    }

    public function forgetAdminDashboard(): void
    {
        Cache::forget(config('dashboard.admin_kpi_cache_key'));
        Cache::forget(config('dashboard.admin_completion_rate_cache_key'));
    }
}
