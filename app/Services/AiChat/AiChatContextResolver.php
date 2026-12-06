<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class AiChatContextResolver
{
    public function resolve(User $student, ?string $sectionId): AiChatContext
    {
        if ($sectionId === null) {
            return new AiChatContext($this->defaultEnrollment($student), null);
        }

        $section = Section::query()
            ->published()
            ->with('chapter.part.certification')
            ->findOrFail($sectionId);
        $certification = $section->chapter?->part?->certification;

        if ($certification === null || $certification->status !== CertificationStatus::Published) {
            throw (new ModelNotFoundException)->setModel(Section::class, [$sectionId]);
        }

        $enrollment = $student->enrollments()
            ->where('certification_id', $certification->id)
            ->whereIn('status', [EnrollmentStatus::Learning->value, EnrollmentStatus::Passed->value])
            ->first();

        if ($enrollment === null) {
            throw (new ModelNotFoundException)->setModel(Section::class, [$sectionId]);
        }

        $enrollment->setRelation('certification', $certification);

        return new AiChatContext($enrollment, $section);
    }

    private function defaultEnrollment(User $student): ?Enrollment
    {
        $enrollment = $student->defaultEnrollment()->with('certification')->first();

        if ($enrollment === null
            || $enrollment->user_id !== $student->id
            || ! in_array($enrollment->status, [EnrollmentStatus::Learning, EnrollmentStatus::Passed], true)) {
            return null;
        }

        return $enrollment;
    }
}
