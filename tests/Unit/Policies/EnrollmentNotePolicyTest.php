<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use App\Policies\EnrollmentNotePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentNotePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_coach_can_view_and_create_but_only_manage_own_note(): void
    {
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $otherCoach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($certification)->learning()->create();
        $this->assignCoach($coach, $certification, $admin);
        $own = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create();
        $other = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($otherCoach)->create();
        $policy = app(EnrollmentNotePolicy::class);

        $this->assertTrue($policy->viewAny($coach, $enrollment));
        $this->assertTrue($policy->create($coach, $enrollment));
        $this->assertTrue($policy->update($coach, $own));
        $this->assertTrue($policy->delete($coach, $own));
        $this->assertTrue($policy->view($coach, $other));
        $this->assertFalse($policy->update($coach, $other));
        $this->assertFalse($policy->delete($coach, $other));
    }

    public function test_admin_can_only_view_notes_and_student_cannot_access_notes(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($admin)->create();
        $policy = app(EnrollmentNotePolicy::class);

        $this->assertTrue($policy->viewAny($admin, $enrollment));
        $this->assertTrue($policy->view($admin, $note));
        $this->assertFalse($policy->create($admin, $enrollment));
        $this->assertFalse($policy->update($admin, $note));
        $this->assertFalse($policy->delete($admin, $note));
        $this->assertFalse($policy->viewAny($student, $enrollment));
        $this->assertFalse($policy->create($student, $enrollment));
        $this->assertFalse($policy->view($student, $note));
    }

    public function test_unassigned_coach_cannot_access_or_manage_notes_by_direct_url(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $enrollment = Enrollment::factory()->learning()->create();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create();
        $policy = app(EnrollmentNotePolicy::class);

        $this->assertFalse($policy->viewAny($coach, $enrollment));
        $this->assertFalse($policy->create($coach, $enrollment));
        $this->assertFalse($policy->view($coach, $note));
        $this->assertFalse($policy->update($coach, $note));
        $this->assertFalse($policy->delete($coach, $note));
    }

    private function assignCoach(User $coach, Certification $certification, User $admin): void
    {
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
        ]);
    }
}
