<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingQuota;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingQuotaHistoryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_displays_only_successful_purchase_quota_transaction(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $succeeded = Payment::factory()->succeeded()->create([
            'user_id' => $student->id,
            'meeting_pack_name' => '成功した5回パック',
            'quantity' => 5,
        ]);
        Payment::factory()->create([
            'user_id' => $student->id,
            'status' => PaymentStatus::Pending,
            'meeting_pack_name' => '処理中パック',
        ]);
        Payment::factory()->failed()->create([
            'user_id' => $student->id,
            'meeting_pack_name' => '失敗パック',
        ]);
        Payment::factory()->canceled()->create([
            'user_id' => $student->id,
            'meeting_pack_name' => 'キャンセルパック',
        ]);
        MeetingQuotaTransaction::factory()->purchased(5, $succeeded->id)->create([
            'user_id' => $student->id,
            'note' => $succeeded->meeting_pack_name,
        ]);

        $this->actingAs($student)
            ->get(route('meeting-quota.history'))
            ->assertOk()
            ->assertSee('成功した5回パック')
            ->assertSee(MeetingQuotaTransactionType::Purchased->label())
            ->assertDontSee('処理中パック')
            ->assertDontSee('失敗パック')
            ->assertDontSee('キャンセルパック');
    }
}
