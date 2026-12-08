<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Certificate;

use App\Models\Certificate;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CertificateDownloadControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    public function test_owner_can_download_own_certificate_as_attachment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certificate = $this->storedCertificateFor($student);

        $response = $this->actingAs($student)->get(route('certificates.download', $certificate));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader(
            'content-disposition',
            'attachment; filename=certificate-'.$certificate->id.'.pdf',
        );
    }

    public function test_graduated_owner_can_download_own_certificate(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $certificate = $this->storedCertificateFor($student);

        $this->actingAs($student)
            ->get(route('certificates.download', $certificate))
            ->assertOk();
    }

    public function test_assigned_coach_and_admin_can_download_certificate(): void
    {
        $student = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();
        $admin = User::factory()->admin()->create();
        $certificate = $this->storedCertificateFor($student);
        CertificationCoachAssignment::create([
            'id' => (string) Str::ulid(),
            'certification_id' => $certificate->certification_id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($coach)
            ->get(route('certificates.download', $certificate))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('certificates.download', $certificate))
            ->assertOk();
    }

    public function test_other_student_and_unassigned_coach_are_forbidden(): void
    {
        $owner = User::factory()->student()->create();
        $certificate = $this->storedCertificateFor($owner);
        $otherStudent = User::factory()->student()->create();
        $unassignedCoach = User::factory()->coach()->create();

        $this->actingAs($otherStudent)
            ->get(route('certificates.download', $certificate))
            ->assertForbidden();

        $this->actingAs($unassignedCoach)
            ->get(route('certificates.download', $certificate))
            ->assertForbidden();
    }

    public function test_missing_physical_file_returns_not_found(): void
    {
        $student = User::factory()->student()->create();
        $enrollment = Enrollment::factory()->for($student)->passed()->create();
        $certificate = Certificate::factory()->forEnrollment($enrollment)->create();

        $this->actingAs($student)
            ->get(route('certificates.download', $certificate))
            ->assertNotFound();
    }

    public function test_invalid_stored_path_returns_not_found_without_reading_it(): void
    {
        $student = User::factory()->student()->create();
        $enrollment = Enrollment::factory()->for($student)->passed()->create();
        $certificate = Certificate::factory()->forEnrollment($enrollment)->create([
            'pdf_path' => '../private-data.txt',
        ]);

        $this->actingAs($student)
            ->get(route('certificates.download', $certificate))
            ->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $certificate = Certificate::factory()->create();

        $this->get(route('certificates.download', $certificate))
            ->assertRedirect('/login');
    }

    private function storedCertificateFor(User $student): Certificate
    {
        $enrollment = Enrollment::factory()->for($student)->passed()->create();
        $certificate = Certificate::factory()->forEnrollment($enrollment)->create();
        Storage::disk('private')->put($certificate->pdf_path, '%PDF-1.4 test');

        return $certificate;
    }
}
