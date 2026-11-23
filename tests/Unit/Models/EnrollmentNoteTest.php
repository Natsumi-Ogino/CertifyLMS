<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_note_belongs_to_enrollment_and_author(): void
    {
        $enrollment = Enrollment::factory()->create();
        $author = User::factory()->coach()->inProgress()->create();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($author)->create();

        $this->assertTrue($note->enrollment->is($enrollment));
        $this->assertTrue($note->author->is($author));
        $this->assertTrue($author->authoredEnrollmentNotes->contains($note));
    }

    public function test_enrollment_has_many_notes(): void
    {
        $enrollment = Enrollment::factory()->create();
        EnrollmentNote::factory()->forEnrollment($enrollment)->count(2)->create();

        $this->assertCount(2, $enrollment->notes);
    }

    public function test_soft_deleted_author_remains_available_for_historical_note(): void
    {
        $author = User::factory()->coach()->inProgress()->create();
        $note = EnrollmentNote::factory()->authoredBy($author)->create();

        $author->delete();

        $this->assertTrue($note->fresh()->author->is($author));
    }
}
