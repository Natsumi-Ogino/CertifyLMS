<?php

declare(strict_types=1);

namespace Tests\Unit\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Exceptions\MeetingPack\MeetingPackNotDeletableException;
use App\Models\MeetingPack;
use App\UseCases\MeetingPack\DestroyAction;
use PHPUnit\Framework\TestCase;

class DestroyActionTest extends TestCase
{
    public function test_plan_with_successful_purchase_cannot_be_deleted(): void
    {
        $plan = new class extends MeetingPack
        {
            public function hasSuccessfulPurchases(): bool
            {
                return true;
            }
        };
        $plan->status = MeetingPackStatus::Draft;

        $this->expectException(MeetingPackNotDeletableException::class);
        $this->expectExceptionMessage('購入履歴がある面談パックは削除できません。');

        (new DestroyAction)($plan);
    }
}
