<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentNoteControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();

        $this->post(route('enrollments.notes.store', $enrollment), ['body' => '確認メモ'])
            ->assertRedirect('/login');
    }

    public function test_assigned_coach_can_create_view_update_and_delete_own_note(): void
    {
        [$admin, $coach, , , $enrollment] = $this->createAssignedContext();

        $this->actingAs($coach)
            ->post(route('enrollments.notes.store', $enrollment), ['body' => '次回面談で苦手分野を確認する。'])
            ->assertRedirect(route('enrollments.show', $enrollment));

        $note = EnrollmentNote::query()->sole();
        $this->assertSame($coach->id, $note->author_user_id);

        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSee('コーチメモ')
            ->assertSee('次回面談で苦手分野を確認する。')
            ->assertSee(route('enrollment-notes.edit', $note));

        $this->actingAs($coach)->get(route('enrollment-notes.edit', $note))
            ->assertOk()
            ->assertSee($note->body);

        $this->actingAs($coach)
            ->patch(route('enrollment-notes.update', $note), ['body' => '更新後のメモ'])
            ->assertRedirect(route('enrollments.show', $enrollment));
        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id, 'body' => '更新後のメモ']);

        $this->actingAs($coach)->delete(route('enrollment-notes.destroy', $note))
            ->assertRedirect(route('enrollments.show', $enrollment));
        $this->assertDatabaseMissing('enrollment_notes', ['id' => $note->id]);

        $this->assertTrue($admin->isNot($coach));
    }

    public function test_assigned_coach_can_view_other_coach_note_but_cannot_modify_it(): void
    {
        [, $coach, $otherCoach, , $enrollment] = $this->createAssignedContext(assignOtherCoach: true);
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($otherCoach)->create([
            'body' => '他コーチからの申し送り',
        ]);

        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSee('他コーチからの申し送り')
            ->assertDontSee(route('enrollment-notes.edit', $note));

        $this->actingAs($coach)->get(route('enrollment-notes.edit', $note))->assertForbidden();
        $this->actingAs($coach)->patchJson(route('enrollment-notes.update', $note), ['body' => '改ざん'])
            ->assertForbidden();
        $this->actingAs($coach)->deleteJson(route('enrollment-notes.destroy', $note))->assertForbidden();
        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id, 'body' => '他コーチからの申し送り']);
    }

    public function test_admin_can_view_all_notes_but_cannot_create_update_or_delete(): void
    {
        [$admin, $coach, , , $enrollment] = $this->createAssignedContext();
        $coachNote = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create([
            'body' => '管理者が閲覧するコーチメモ',
        ]);

        $this->actingAs($admin)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSee('管理者が閲覧するコーチメモ')
            ->assertDontSee('新規メモ')
            ->assertDontSee(route('enrollment-notes.edit', $coachNote));

        $this->actingAs($admin)
            ->postJson(route('enrollments.notes.store', $enrollment), ['body' => '管理者による不正追加'])
            ->assertForbidden();
        $this->actingAs($admin)->get(route('enrollment-notes.edit', $coachNote))->assertForbidden();
        $this->actingAs($admin)
            ->patchJson(route('enrollment-notes.update', $coachNote), ['body' => '管理者による不正更新'])
            ->assertForbidden();
        $this->actingAs($admin)->deleteJson(route('enrollment-notes.destroy', $coachNote))->assertForbidden();
        $this->assertDatabaseHas('enrollment_notes', [
            'id' => $coachNote->id,
            'body' => '管理者が閲覧するコーチメモ',
        ]);
    }

    public function test_student_cannot_see_note_section_or_operate_notes_by_direct_url(): void
    {
        [, $coach, , $student, $enrollment] = $this->createAssignedContext();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create([
            'body' => '受講生には非公開のメモ',
        ]);

        $this->actingAs($student)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertDontSee('コーチメモ')
            ->assertDontSee('受講生には非公開のメモ');

        $this->actingAs($student)->postJson(route('enrollments.notes.store', $enrollment), ['body' => '不正追加'])
            ->assertForbidden();
        $this->actingAs($student)->get(route('enrollment-notes.edit', $note))->assertForbidden();
        $this->actingAs($student)->patchJson(route('enrollment-notes.update', $note), ['body' => '不正更新'])
            ->assertForbidden();
        $this->actingAs($student)->deleteJson(route('enrollment-notes.destroy', $note))->assertForbidden();
    }

    public function test_unassigned_coach_cannot_view_or_operate_notes_by_direct_url(): void
    {
        [, $assignedCoach, $unassignedCoach, , $enrollment] = $this->createAssignedContext();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($assignedCoach)->create();

        $this->actingAs($unassignedCoach)->get(route('enrollments.show', $enrollment))->assertForbidden();
        $this->actingAs($unassignedCoach)
            ->postJson(route('enrollments.notes.store', $enrollment), ['body' => '不正追加'])
            ->assertForbidden();
        $this->actingAs($unassignedCoach)->get(route('enrollment-notes.edit', $note))->assertForbidden();
        $this->actingAs($unassignedCoach)
            ->patchJson(route('enrollment-notes.update', $note), ['body' => '不正更新'])
            ->assertForbidden();
        $this->actingAs($unassignedCoach)->deleteJson(route('enrollment-notes.destroy', $note))->assertForbidden();
    }

    public function test_reassigned_coach_can_view_historical_notes_again(): void
    {
        [$admin, $coach, , , $enrollment] = $this->createAssignedContext();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create([
            'body' => '再割り当て前に作成したメモ',
        ]);
        $assignment = CertificationCoachAssignment::query()
            ->where('certification_id', $enrollment->certification_id)
            ->where('user_id', $coach->id)
            ->sole();

        $assignment->update(['unassigned_at' => now()]);

        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))->assertForbidden();
        $this->actingAs($coach)->get(route('enrollment-notes.edit', $note))->assertForbidden();

        $assignment->update([
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);

        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSee('再割り当て前に作成したメモ')
            ->assertSee(route('enrollment-notes.edit', $note));
    }

    public function test_body_is_required_and_limited_to_2000_characters(): void
    {
        [, $coach, , , $enrollment] = $this->createAssignedContext();

        $this->actingAs($coach)->post(route('enrollments.notes.store', $enrollment), ['body' => ''])
            ->assertSessionHasErrors('body');
        $this->actingAs($coach)->post(route('enrollments.notes.store', $enrollment), [
            'body' => str_repeat('あ', 2001),
        ])->assertSessionHasErrors('body');

        $this->assertDatabaseCount('enrollment_notes', 0);
    }

    public function test_notes_are_displayed_newest_first(): void
    {
        [, $coach, , , $enrollment] = $this->createAssignedContext();
        EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create([
            'body' => '古いメモ',
            'created_at' => now()->subDay(),
        ]);
        EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create([
            'body' => '新しいメモ',
            'created_at' => now(),
        ]);

        $this->actingAs($coach)->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertSeeInOrder(['新しいメモ', '古いメモ']);
    }

    public function test_deleting_enrollment_physically_deletes_its_notes(): void
    {
        [, $coach, , $student, $enrollment] = $this->createAssignedContext();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->authoredBy($coach)->create();

        $this->actingAs($student)->delete(route('enrollments.destroy', $enrollment))->assertRedirect();

        $this->assertSoftDeleted('enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseMissing('enrollment_notes', ['id' => $note->id]);
    }

    /** @return array{User, User, User, User, Enrollment} */
    private function createAssignedContext(bool $assignOtherCoach = false): array
    {
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $otherCoach = User::factory()->coach()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($student)->for($certification)->learning()->create();

        $this->assignCoach($coach, $certification, $admin);
        if ($assignOtherCoach) {
            $this->assignCoach($otherCoach, $certification, $admin);
        }

        return [$admin, $coach, $otherCoach, $student, $enrollment];
    }

    private function assignCoach(User $coach, Certification $certification, User $admin): void
    {
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
        ]);
    }
}
