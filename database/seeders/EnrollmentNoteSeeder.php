<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Database\Seeder;

final class EnrollmentNoteSeeder extends Seeder
{
    public function run(): void
    {
        Enrollment::query()
            ->where('status', EnrollmentStatus::Learning->value)
            ->with(['certification.coaches' => fn ($query) => $query->orderBy('users.created_at')])
            ->orderBy('created_at')
            ->limit(6)
            ->get()
            ->each(function (Enrollment $enrollment): void {
                $coaches = $enrollment->certification?->coaches ?? collect();

                foreach ($coaches->take(2) as $coachIndex => $coach) {
                    $this->firstOrCreate(
                        $enrollment,
                        $coach,
                        $coachIndex === 0
                            ? '次回面談で学習ペースと苦手分野を確認する。'
                            : '質問掲示板の回答状況を継続して見守る。',
                    );
                }
            });
    }

    private function firstOrCreate(Enrollment $enrollment, User $author, string $body): void
    {
        EnrollmentNote::query()->firstOrCreate([
            'enrollment_id' => $enrollment->id,
            'author_user_id' => $author->id,
            'body' => $body,
        ]);
    }
}
