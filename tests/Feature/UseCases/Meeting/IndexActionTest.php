<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Models\Meeting;
use App\Models\User;
use App\UseCases\Meeting\IndexAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_only_students_own_upcoming_meetings_and_remaining_quota(): void
    {
        $student = User::factory()->student()->create(['max_meetings' => 3]);
        $otherStudent = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();
        $own = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
        ]);
        Meeting::factory()->reserved()->forCoach($coach)->forStudent($otherStudent)->create([
            'scheduled_at' => now()->addDays(2)->startOfHour(),
        ]);

        $result = app(IndexAction::class)($student, []);

        $this->assertSame('upcoming', $result['filter']);
        $this->assertSame(3, $result['meetingsRemaining']);
        $this->assertTrue($result['meetings']->contains('id', $own->id));
        $this->assertCount(1, $result['meetings']);
    }

    public function test_past_filter_excludes_upcoming_meetings(): void
    {
        $student = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();
        $past = Meeting::factory()->completed()->forCoach($coach)->forStudent($student)->create();
        Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
        ]);

        $result = app(IndexAction::class)($student, ['filter' => 'past']);

        $this->assertSame('past', $result['filter']);
        $this->assertTrue($result['meetings']->contains('id', $past->id));
        $this->assertCount(1, $result['meetings']);
    }
}
