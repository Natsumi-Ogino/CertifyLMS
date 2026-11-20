<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnrollmentGoalControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();

        $this->post(route('enrollments.goals.store', $enrollment), $this->validPayload())
            ->assertRedirect('/login');
    }

    public function test_owner_can_create_goal_for_own_learning_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), $this->validPayload())
            ->assertRedirect(route('enrollments.show', $enrollment));

        $this->assertDatabaseHas('enrollment_goals', [
            'enrollment_id' => $enrollment->id,
            'title' => '過去問を5年分解く',
            'description' => '毎日1年分ずつ進める。',
            'target_date' => '2026-12-31',
        ]);
    }

    public function test_create_validates_input_limits_and_date_format(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $this->actingAs($student)->post(route('enrollments.goals.store', $enrollment), [
            'title' => str_repeat('a', 101),
            'description' => str_repeat('b', 1001),
            'target_date' => 'not-a-date',
        ])->assertSessionHasErrors(['title', 'description', 'target_date']);

        $this->assertDatabaseCount('enrollment_goals', 0);
    }

    public function test_goal_accepts_nullable_description_and_target_date(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $this->actingAs($student)->post(route('enrollments.goals.store', $enrollment), [
            'title' => '期日未設定の目標',
            'description' => null,
            'target_date' => null,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('enrollment_goals', [
            'enrollment_id' => $enrollment->id,
            'title' => '期日未設定の目標',
            'description' => null,
            'target_date' => null,
        ]);
    }

    public function test_owner_can_edit_and_update_goal(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();

        $this->actingAs($student)->get(route('enrollment-goals.edit', $goal))
            ->assertOk()
            ->assertSee($goal->title);

        $this->actingAs($student)->patch(route('enrollment-goals.update', $goal), [
            ...$this->validPayload(),
            'title' => '更新後の目標',
        ])->assertRedirect(route('enrollments.show', $enrollment));

        $this->assertDatabaseHas('enrollment_goals', [
            'id' => $goal->id,
            'title' => '更新後の目標',
        ]);
    }

    public function test_owner_can_delete_goal_physically(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();

        $this->actingAs($student)->delete(route('enrollment-goals.destroy', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment));

        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
    }

    public function test_owner_can_mark_and_unmark_goal_as_achieved(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create(['achieved_at' => null]);

        $this->actingAs($student)->post(route('enrollment-goals.markAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment));
        $this->assertNotNull($goal->fresh()->achieved_at);

        $this->actingAs($student)->delete(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $enrollment));
        $this->assertNull($goal->fresh()->achieved_at);
    }

    public function test_other_student_cannot_operate_goal_by_direct_url(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($owner)->learning()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();

        $this->actingAs($other)->postJson(route('enrollments.goals.store', $enrollment), $this->validPayload())
            ->assertForbidden();
        $this->actingAs($other)->get(route('enrollment-goals.edit', $goal))
            ->assertForbidden();
        $this->actingAs($other)->patchJson(route('enrollment-goals.update', $goal), $this->validPayload())
            ->assertForbidden();
        $this->actingAs($other)->deleteJson(route('enrollment-goals.destroy', $goal))
            ->assertForbidden();
        $this->actingAs($other)->postJson(route('enrollment-goals.markAchieved', $goal))
            ->assertForbidden();

        $goal->update(['achieved_at' => now()]);
        $this->actingAs($other)->deleteJson(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertForbidden();
    }

    public function test_admin_and_coach_can_view_but_cannot_operate_goals(): void
    {
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($student)->for($certification)->learning()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create(['title' => '閲覧専用目標']);
        $this->assignCoach($coach, $certification, $admin);

        $this->actingAs($admin)->get(route('enrollments.show', $enrollment))
            ->assertOk()->assertSee('閲覧専用目標')->assertDontSee('目標を追加');
        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))
            ->assertOk()->assertSee('閲覧専用目標')->assertDontSee('目標を追加');

        $this->actingAs($admin)->patchJson(route('enrollment-goals.update', $goal), $this->validPayload())
            ->assertForbidden();
        $this->actingAs($coach)->deleteJson(route('enrollment-goals.destroy', $goal))
            ->assertForbidden();
    }

    public function test_unassigned_coach_cannot_view_enrollment_goals(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $enrollment = Enrollment::factory()->learning()->create();
        EnrollmentGoal::factory()->forEnrollment($enrollment)->create();

        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))->assertForbidden();
    }

    public function test_graduated_student_cannot_operate_goals(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $this->actingAs($student)
            ->postJson(route('enrollments.goals.store', $enrollment), $this->validPayload())
            ->assertForbidden();
    }

    public function test_owner_cannot_operate_goal_for_non_learning_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $passed = Enrollment::factory()->for($student)->passed()->create();
        $failed = Enrollment::factory()->for($student)->failed()->create();

        $this->actingAs($student)->postJson(route('enrollments.goals.store', $passed), $this->validPayload())
            ->assertForbidden();
        $this->actingAs($student)->postJson(route('enrollments.goals.store', $failed), $this->validPayload())
            ->assertForbidden();
    }

    public function test_enrollment_detail_uses_confirmed_goal_display_order(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();

        $undated = EnrollmentGoal::factory()->forEnrollment($enrollment)->create([
            'title' => '期日なし未達成', 'target_date' => null, 'achieved_at' => null,
        ]);
        $later = EnrollmentGoal::factory()->forEnrollment($enrollment)->create([
            'title' => '期日が後の未達成', 'target_date' => '2026-12-20', 'achieved_at' => null,
        ]);
        $earlier = EnrollmentGoal::factory()->forEnrollment($enrollment)->create([
            'title' => '期日が近い未達成', 'target_date' => '2026-12-10', 'achieved_at' => null,
        ]);
        $olderAchieved = EnrollmentGoal::factory()->forEnrollment($enrollment)->create([
            'title' => '古い達成済み', 'achieved_at' => now()->subDays(2),
        ]);
        $newerAchieved = EnrollmentGoal::factory()->forEnrollment($enrollment)->create([
            'title' => '新しい達成済み', 'achieved_at' => now()->subDay(),
        ]);

        $this->actingAs($student)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSeeInOrder([
                $earlier->title,
                $later->title,
                $undated->title,
                $newerAchieved->title,
                $olderAchieved->title,
            ]);
    }

    public function test_deleting_enrollment_physically_deletes_its_goals(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();

        $this->actingAs($student)->delete(route('enrollments.destroy', $enrollment))->assertRedirect();

        $this->assertSoftDeleted('enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
    }

    /** @return array{title: string, description: string, target_date: string} */
    private function validPayload(): array
    {
        return [
            'title' => '過去問を5年分解く',
            'description' => '毎日1年分ずつ進める。',
            'target_date' => '2026-12-31',
        ];
    }

    private function assignCoach(User $coach, Certification $certification, User $admin): void
    {
        CertificationCoachAssignment::query()->create([
            'id' => (string) Str::ulid(),
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);
    }
}
