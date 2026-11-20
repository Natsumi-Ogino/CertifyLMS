<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentGoalTest extends TestCase
{
    use RefreshDatabase;

    public function test_goal_belongs_to_enrollment_and_casts_dates(): void
    {
        $enrollment = Enrollment::factory()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create([
            'target_date' => '2026-12-31',
            'achieved_at' => now(),
        ]);

        $this->assertTrue($goal->enrollment->is($enrollment));
        $this->assertSame('2026-12-31', $goal->target_date->toDateString());
        $this->assertTrue($goal->isAchieved());
    }

    public function test_enrollment_has_many_goals(): void
    {
        $enrollment = Enrollment::factory()->create();
        EnrollmentGoal::factory()->forEnrollment($enrollment)->count(2)->create();

        $this->assertCount(2, $enrollment->goals);
    }
}
