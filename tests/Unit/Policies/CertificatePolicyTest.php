<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certificate;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use App\Policies\CertificatePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CertificatePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_download_only_own_certificate(): void
    {
        $owner = User::factory()->student()->create();
        $other = User::factory()->student()->create();
        $enrollment = Enrollment::factory()->for($owner)->passed()->create();
        $certificate = Certificate::factory()->forEnrollment($enrollment)->create();
        $policy = new CertificatePolicy;

        $this->assertTrue($policy->download($owner, $certificate));
        $this->assertFalse($policy->download($other, $certificate));
    }

    public function test_admin_can_download_any_certificate(): void
    {
        $admin = User::factory()->admin()->create();
        $certificate = Certificate::factory()->create();

        $this->assertTrue((new CertificatePolicy)->download($admin, $certificate));
    }

    public function test_coach_can_download_only_certificate_for_assigned_certification(): void
    {
        $coach = User::factory()->coach()->create();
        $admin = User::factory()->admin()->create();
        $assignedEnrollment = Enrollment::factory()->passed()->create();
        $otherEnrollment = Enrollment::factory()->passed()->create();
        CertificationCoachAssignment::create([
            'id' => (string) Str::ulid(),
            'certification_id' => $assignedEnrollment->certification_id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);
        $assigned = Certificate::factory()->forEnrollment($assignedEnrollment)->create();
        $other = Certificate::factory()->forEnrollment($otherEnrollment)->create();
        $policy = new CertificatePolicy;

        $this->assertTrue($policy->download($coach, $assigned));
        $this->assertFalse($policy->download($coach, $other));
    }
}
