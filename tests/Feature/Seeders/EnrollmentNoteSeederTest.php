<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Database\Seeders\EnrollmentNoteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentNoteSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_notes_without_duplicates(): void
    {
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($certification)->learning()->create();
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
        ]);

        $this->seed(EnrollmentNoteSeeder::class);
        $this->seed(EnrollmentNoteSeeder::class);

        $notes = EnrollmentNote::query()->where('enrollment_id', $enrollment->id)->get();

        $this->assertCount(1, $notes);
        $this->assertTrue($notes->contains('author_user_id', $coach->id));
        $this->assertFalse($notes->contains('author_user_id', $admin->id));
    }
}
