<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Exceptions\Mentoring\MeetingStatusTransitionException;
use App\Models\Meeting;
use App\UseCases\Meeting\UpsertMemoAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpsertMemoActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_memo_for_reserved_meeting(): void
    {
        $meeting = Meeting::factory()->reserved()->create();

        $memo = app(UpsertMemoAction::class)($meeting, '初回メモ');

        $this->assertSame($meeting->id, $memo->meeting_id);
        $this->assertSame('初回メモ', $memo->body);
        $this->assertDatabaseCount('meeting_memos', 1);
    }

    public function test_updates_existing_memo_without_creating_duplicate(): void
    {
        $meeting = Meeting::factory()->completed()->create();
        $action = app(UpsertMemoAction::class);
        $action($meeting, '更新前');

        $memo = $action($meeting, '更新後');

        $this->assertSame('更新後', $memo->body);
        $this->assertDatabaseCount('meeting_memos', 1);
    }

    public function test_rejects_memo_for_canceled_meeting(): void
    {
        $meeting = Meeting::factory()->canceled()->create();

        try {
            app(UpsertMemoAction::class)($meeting, '保存不可');
            $this->fail('MeetingStatusTransitionException が送出されるはずです。');
        } catch (MeetingStatusTransitionException) {
            $this->assertDatabaseMissing('meeting_memos', ['meeting_id' => $meeting->id]);
        }
    }
}
