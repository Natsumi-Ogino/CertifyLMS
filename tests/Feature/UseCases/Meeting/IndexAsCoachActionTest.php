<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\User;
use App\UseCases\Meeting\IndexAsCoachAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexAsCoachActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_only_assigned_coachs_meetings_in_upcoming_order(): void
    {
        $coach = User::factory()->coach()->create();
        $otherCoach = User::factory()->coach()->create();
        $student = User::factory()->student()->create();
        $later = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);
        $sooner = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(2)->startOfHour(),
        ]);
        Meeting::factory()->reserved()->forCoach($otherCoach)->forStudent($student)->create([
            'scheduled_at' => now()->addDay()->startOfHour(),
        ]);

        $result = app(IndexAsCoachAction::class)($coach, []);

        $this->assertSame([$sooner->id, $later->id], $result['meetings']->pluck('id')->all());
        $this->assertSame('upcoming', $result['filter']);
        $this->assertNull($result['studentFilter']);
        $this->assertNull($result['enrollmentFilter']);
    }

    public function test_applies_student_and_enrollment_filters(): void
    {
        $coach = User::factory()->coach()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $enrollment = Enrollment::factory()->for($student)->create();
        $target = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'enrollment_id' => $enrollment->id,
            'scheduled_at' => now()->addDay()->startOfHour(),
        ]);
        Meeting::factory()->reserved()->forCoach($coach)->forStudent($otherStudent)->create([
            'scheduled_at' => now()->addDays(2)->startOfHour(),
        ]);

        $result = app(IndexAsCoachAction::class)($coach, [
            'filter' => 'all',
            'student' => $student->id,
            'enrollment' => $enrollment->id,
        ]);

        $this->assertSame([$target->id], $result['meetings']->pluck('id')->all());
        $this->assertSame($student->id, $result['studentFilter']);
        $this->assertSame($enrollment->id, $result['enrollmentFilter']);
    }
}
