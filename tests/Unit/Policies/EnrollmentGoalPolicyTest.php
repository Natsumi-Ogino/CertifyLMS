<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use App\Policies\EnrollmentGoalPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentGoalPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_in_progress_owner_of_learning_enrollment_can_manage_goal(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($owner)->learning()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();
        $policy = app(EnrollmentGoalPolicy::class);

        $this->assertTrue($policy->create($owner, $enrollment));
        $this->assertTrue($policy->update($owner, $goal));
        $this->assertTrue($policy->delete($owner, $goal));
        $this->assertFalse($policy->create($other, $enrollment));
        $this->assertFalse($policy->update($other, $goal));
    }

    public function test_achievement_abilities_match_current_state(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($owner)->learning()->create();
        $unachieved = EnrollmentGoal::factory()->forEnrollment($enrollment)->create(['achieved_at' => null]);
        $achieved = EnrollmentGoal::factory()->forEnrollment($enrollment)->achieved()->create();
        $policy = app(EnrollmentGoalPolicy::class);

        $this->assertTrue($policy->markAchieved($owner, $unachieved));
        $this->assertFalse($policy->unmarkAchieved($owner, $unachieved));
        $this->assertFalse($policy->markAchieved($owner, $achieved));
        $this->assertTrue($policy->unmarkAchieved($owner, $achieved));
    }

    public function test_owner_cannot_manage_goal_when_user_or_enrollment_is_inactive(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $graduatedEnrollment = Enrollment::factory()->for($graduated)->learning()->create();
        $student = User::factory()->student()->inProgress()->create();
        $passedEnrollment = Enrollment::factory()->for($student)->passed()->create();
        $policy = app(EnrollmentGoalPolicy::class);

        $this->assertFalse($policy->create($graduated, $graduatedEnrollment));
        $this->assertFalse($policy->create($student, $passedEnrollment));
    }
}
