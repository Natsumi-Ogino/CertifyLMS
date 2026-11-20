<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

final class MarkAchievedAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        return DB::transaction(function () use ($goal): EnrollmentGoal {
            $lockedGoal = EnrollmentGoal::query()->lockForUpdate()->findOrFail($goal->id);

            if (! $lockedGoal->isAchieved()) {
                $lockedGoal->update(['achieved_at' => now()]);
            }

            return $lockedGoal->refresh();
        });
    }
}
