<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\Certificate;
use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use App\Policies\CertificatePolicy;
use Database\Seeders\CertificateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CertificateSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_multiple_certificates_with_physical_private_pdfs(): void
    {
        Storage::fake('private');
        $graduates = User::factory()->student()->graduated()->count(2)->create();
        $coachOne = User::factory()->coach()->create();
        $coachTwo = User::factory()->coach()->create();
        $admin = User::factory()->admin()->create();
        $firstCertification = Certification::factory()->published()->create([
            'created_at' => now()->subMinute(),
        ]);
        $lastCertification = Certification::factory()->published()->create([
            'created_at' => now(),
        ]);
        CertificationCoachAssignment::create([
            'id' => (string) Str::ulid(),
            'certification_id' => $firstCertification->id,
            'user_id' => $coachOne->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);
        CertificationCoachAssignment::create([
            'id' => (string) Str::ulid(),
            'certification_id' => $lastCertification->id,
            'user_id' => $coachTwo->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);

        $this->seed(CertificateSeeder::class);

        $this->assertDatabaseCount('certificates', 2);

        Certificate::query()->each(function ($certificate): void {
            Storage::disk('private')->assertExists($certificate->pdf_path);
            $this->assertStringStartsWith(
                '%PDF-',
                Storage::disk('private')->get($certificate->pdf_path),
            );
        });

        $firstCertificate = $graduates[0]->certificates()->firstOrFail();
        $secondCertificate = $graduates[1]->certificates()->firstOrFail();
        $policy = new CertificatePolicy;

        $this->assertTrue($policy->download($coachOne, $firstCertificate));
        $this->assertFalse($policy->download($coachOne, $secondCertificate));
        $this->assertTrue($policy->download($coachTwo, $secondCertificate));
        $this->assertFalse($policy->download($coachTwo, $firstCertificate));

        $activeStudent = User::factory()->student()->inProgress()->create();
        $activeEnrollment = Enrollment::factory()
            ->for($activeStudent)
            ->for($firstCertification)
            ->passed()
            ->create();
        $legacyCertificate = Certificate::factory()->forEnrollment($activeEnrollment)->create();
        $enrollmentCount = Enrollment::query()->count();
        Storage::disk('private')->delete($firstCertificate->pdf_path);

        $this->seed(CertificateSeeder::class);

        $this->assertDatabaseCount('certificates', 3);
        $this->assertSame($enrollmentCount, Enrollment::query()->count());
        Storage::disk('private')->assertExists($firstCertificate->pdf_path);
        Storage::disk('private')->assertExists($legacyCertificate->pdf_path);
    }
}
