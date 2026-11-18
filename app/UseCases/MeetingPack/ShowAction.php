<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;
use Illuminate\Support\Facades\Schema;

final class ShowAction
{
    public function __invoke(MeetingPack $plan): MeetingPack
    {
        $plan->load(['createdBy', 'updatedBy']);

        if (class_exists('App\\Models\\Payment') && Schema::hasTable('payments')) {
            $plan->load(['payments' => function ($query): void {
                $query->with('user')->latest()->limit(20);
            }]);
        } else {
            $plan->setRelation('payments', collect());
        }

        return $plan;
    }
}
