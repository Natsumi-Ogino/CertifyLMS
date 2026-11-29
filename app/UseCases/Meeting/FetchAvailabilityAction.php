<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Models\Enrollment;
use App\Services\MeetingAvailabilityService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class FetchAvailabilityAction
{
    public function __construct(
        private readonly MeetingAvailabilityService $availability,
    ) {}

    /**
     * @param array{date: string} $validated
     *
     * @return array{date: Carbon, slots: Collection<int, array{slot_start: Carbon, slot_end: Carbon, available_coach_count: int}>}
     */
    public function __invoke(Enrollment $enrollment, array $validated): array
    {
        $date = Carbon::parse($validated['date']);
        $certification = $enrollment->loadMissing('certification')->certification;

        return [
            'date' => $date,
            'slots' => $this->availability->slotsForCertification($certification, $date),
        ];
    }
}
