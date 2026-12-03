<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Learning;

use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Part;
use App\Models\Section;
use App\Models\SectionProgress;
use App\Services\Learning\LearningProgressService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearningProgressServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_summarize_returns_zero_when_certification_has_no_published_content(): void
    {
        $enrollment = Enrollment::factory()->create();

        $summary = app(LearningProgressService::class)->summarize($enrollment);

        $this->assertSame(0, $summary->sectionsTotal);
        $this->assertSame(0, $summary->sectionsCompleted);
        $this->assertSame(0.0, $summary->sectionCompletionRatio);
        $this->assertSame(0, $summary->chaptersTotal);
        $this->assertSame(0, $summary->chaptersCompleted);
        $this->assertSame(0.0, $summary->chapterCompletionRatio);
        $this->assertSame(0, $summary->partsTotal);
        $this->assertSame(0, $summary->partsCompleted);
        $this->assertSame(0.0, $summary->partCompletionRatio);
        $this->assertSame(0.0, $summary->overallCompletionRatio);
    }

    public function test_summarize_preserves_four_level_progress_rules(): void
    {
        $certification = Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($certification)->learning()->create();

        $firstPart = Part::factory()->forCertification($certification)->published()->create();
        $completedChapter = Chapter::factory()->forPart($firstPart)->published()->create();
        $completedSections = Section::factory()->count(2)->forChapter($completedChapter)->published()->create();
        $incompleteChapter = Chapter::factory()->forPart($firstPart)->published()->create();
        Section::factory()->forChapter($incompleteChapter)->published()->create();

        $completedPart = Part::factory()->forCertification($certification)->published()->create();
        $completedPartChapter = Chapter::factory()->forPart($completedPart)->published()->create();
        $completedPartSection = Section::factory()->forChapter($completedPartChapter)->published()->create();

        Part::factory()->forCertification($certification)->published()->create();

        $draftPart = Part::factory()->forCertification($certification)->draft()->create();
        $draftPartChapter = Chapter::factory()->forPart($draftPart)->published()->create();
        $draftPartSection = Section::factory()->forChapter($draftPartChapter)->published()->create();
        $draftChapter = Chapter::factory()->forPart($firstPart)->draft()->create();
        $draftChapterSection = Section::factory()->forChapter($draftChapter)->published()->create();
        Section::factory()->forChapter($incompleteChapter)->draft()->create();

        foreach ($completedSections->push($completedPartSection, $draftPartSection, $draftChapterSection) as $section) {
            SectionProgress::factory()->forEnrollment($enrollment)->forSection($section)->create();
        }

        $summary = app(LearningProgressService::class)->summarize($enrollment);

        $this->assertSame(4, $summary->sectionsTotal);
        $this->assertSame(3, $summary->sectionsCompleted);
        $this->assertSame(0.75, $summary->sectionCompletionRatio);
        $this->assertSame(3, $summary->chaptersTotal);
        $this->assertSame(2, $summary->chaptersCompleted);
        $this->assertSame(0.6667, $summary->chapterCompletionRatio);
        $this->assertSame(3, $summary->partsTotal);
        $this->assertSame(1, $summary->partsCompleted);
        $this->assertSame(0.3333, $summary->partCompletionRatio);
        $this->assertSame(0.75, $summary->overallCompletionRatio);
    }

    public function test_batch_section_completion_ratios_handles_multiple_enrollments_and_empty_content(): void
    {
        $certification = Certification::factory()->published()->create();
        $part = Part::factory()->forCertification($certification)->published()->create();
        $chapter = Chapter::factory()->forPart($part)->published()->create();
        $sections = Section::factory()->count(2)->forChapter($chapter)->published()->create();

        $halfComplete = Enrollment::factory()->for($certification)->learning()->create();
        $fullyComplete = Enrollment::factory()->for($certification)->learning()->create();
        $emptyCertification = Certification::factory()->published()->create();
        $noContent = Enrollment::factory()->for($emptyCertification)->learning()->create();

        SectionProgress::factory()->forEnrollment($halfComplete)->forSection($sections[0])->create();
        foreach ($sections as $section) {
            SectionProgress::factory()->forEnrollment($fullyComplete)->forSection($section)->create();
        }

        $ratios = app(LearningProgressService::class)->batchSectionCompletionRatios(
            new EloquentCollection([$halfComplete, $fullyComplete, $noContent]),
        );

        $this->assertSame(0.5, $ratios[$halfComplete->id]);
        $this->assertSame(1.0, $ratios[$fullyComplete->id]);
        $this->assertSame(0.0, $ratios[$noContent->id]);
    }

    public function test_batch_section_completion_ratios_returns_empty_array_for_no_enrollments(): void
    {
        $this->assertSame(
            [],
            app(LearningProgressService::class)->batchSectionCompletionRatios(new EloquentCollection),
        );
    }

    public function test_completed_section_counts_by_chapter_counts_only_published_sections(): void
    {
        $certification = Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($certification)->learning()->create();
        $part = Part::factory()->forCertification($certification)->published()->create();
        $firstChapter = Chapter::factory()->forPart($part)->published()->create();
        $secondChapter = Chapter::factory()->forPart($part)->published()->create();
        $firstPublished = Section::factory()->forChapter($firstChapter)->published()->create();
        $secondPublished = Section::factory()->forChapter($secondChapter)->published()->create();
        $draftSection = Section::factory()->forChapter($firstChapter)->draft()->create();

        foreach ([$firstPublished, $secondPublished, $draftSection] as $section) {
            SectionProgress::factory()->forEnrollment($enrollment)->forSection($section)->create();
        }

        $counts = app(LearningProgressService::class)->completedSectionCountsByChapter(
            $enrollment,
            new EloquentCollection([$firstChapter, $secondChapter]),
        );

        $this->assertSame(1, $counts[$firstChapter->id]);
        $this->assertSame(1, $counts[$secondChapter->id]);
    }
}
