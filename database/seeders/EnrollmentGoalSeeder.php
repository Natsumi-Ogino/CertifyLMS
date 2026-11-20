<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Database\Seeder;

final class EnrollmentGoalSeeder extends Seeder
{
    public function run(): void
    {
        $fixedStudent = User::query()->where('email', 'student@certify-lms.test')->first();
        $fixedEnrollment = $fixedStudent?->enrollments()
            ->where('status', EnrollmentStatus::Learning->value)
            ->orderBy('created_at')
            ->first();

        if ($fixedEnrollment !== null) {
            $this->createFixedGoals($fixedEnrollment);
        }

        $demoEnrollments = Enrollment::query()
            ->where('status', EnrollmentStatus::Learning->value)
            ->whereHas('user', fn ($query) => $query
                ->where('role', UserRole::Student->value)
                ->where('status', UserStatus::InProgress->value)
                ->when($fixedStudent !== null, fn ($users) => $users->whereKeyNot($fixedStudent->id)))
            ->orderBy('created_at')
            ->limit(6)
            ->get();

        foreach ($demoEnrollments as $index => $enrollment) {
            EnrollmentGoal::query()->firstOrCreate(
                [
                    'enrollment_id' => $enrollment->id,
                    'title' => '今週の学習目標 '.($index + 1),
                ],
                [
                    'description' => '担当コーチとの面談で確認する個人目標です。',
                    'target_date' => now()->addDays(7 + $index)->toDateString(),
                    'achieved_at' => $index % 3 === 0 ? now()->subDays($index + 1) : null,
                ],
            );
        }
    }

    private function createFixedGoals(Enrollment $enrollment): void
    {
        EnrollmentGoal::query()->firstOrCreate(
            ['enrollment_id' => $enrollment->id, 'title' => '過去問5年分を解き終える'],
            [
                'description' => '苦手分野を記録しながら、過去問を最後まで解く。',
                'target_date' => now()->addWeeks(3)->toDateString(),
                'achieved_at' => null,
            ],
        );

        EnrollmentGoal::query()->firstOrCreate(
            ['enrollment_id' => $enrollment->id, 'title' => '毎日30分の学習を1週間続ける'],
            [
                'description' => '朝の時間を使って学習習慣を作る。',
                'target_date' => now()->subWeek()->toDateString(),
                'achieved_at' => now()->subDays(2),
            ],
        );

        EnrollmentGoal::query()->firstOrCreate(
            ['enrollment_id' => $enrollment->id, 'title' => '模擬試験の復習を完了する'],
            [
                'description' => null,
                'target_date' => null,
                'achieved_at' => null,
            ],
        );
    }
}
