<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Database\Seeders\EnrollmentGoalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentGoalSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_student_receives_achieved_and_unachieved_goals_without_duplicates(): void
    {
        $student = User::factory()->student()->inProgress()->create([
            'email' => 'student@certify-lms.test',
        ]);
        $enrollment = Enrollment::factory()
            ->for($student)
            ->for(Certification::factory()->published())
            ->learning()
            ->create();

        $this->seed(EnrollmentGoalSeeder::class);
        $this->seed(EnrollmentGoalSeeder::class);

        $goals = EnrollmentGoal::query()
            ->where('enrollment_id', $enrollment->id)
            ->get();

        $this->assertCount(3, $goals);
        $this->assertTrue($goals->contains(fn (EnrollmentGoal $goal) => $goal->achieved_at === null));
        $this->assertTrue($goals->contains(fn (EnrollmentGoal $goal) => $goal->achieved_at !== null));
    }
}
