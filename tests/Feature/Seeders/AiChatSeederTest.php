<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Enums\AiChatMessageStatus;
use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Part;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\AiChatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiChatSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_required_history_context_and_error_scenarios_for_fixed_student(): void
    {
        $student = User::factory()->student()->inProgress()->create([
            'email' => 'student@certify-lms.test',
        ]);
        $certification = Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($student)->for($certification)->learning()->create();
        $student->update(['default_enrollment_id' => $enrollment->id]);
        $part = Part::factory()->published()->forCertification($certification)->create();
        $chapter = Chapter::factory()->published()->forPart($part)->create();
        Section::factory()->published()->forChapter($chapter)->create();

        $this->seed(AiChatSeeder::class);

        $this->assertDatabaseCount('ai_chat_conversations', 3);
        $this->assertDatabaseHas('ai_chat_conversations', [
            'user_id' => $student->id,
            'section_id' => null,
        ]);
        $this->assertDatabaseHas('ai_chat_messages', [
            'status' => AiChatMessageStatus::Error->value,
            'upstream_status' => 503,
        ]);
        $this->assertTrue(
            $student->aiChatConversations()->whereNotNull('section_id')->exists(),
            'Sectionに紐づくAI相談が投入されていません。',
        );
    }
}
