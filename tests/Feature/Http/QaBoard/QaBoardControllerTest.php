<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class QaBoardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/qa-board')->assertRedirect('/login');
    }

    public function test_graduated_student_is_forbidden(): void
    {
        $graduated = User::factory()->student()->graduated()->create();

        $this->actingAs($graduated)->get(route('qa-board.index'))->assertForbidden();
    }

    public function test_student_can_create_question_for_published_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();

        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => '二分探索について',
            'body' => '計算量の考え方が分かりません。',
        ]);

        $thread = QaThread::query()->firstOrFail();
        $response->assertRedirect(route('qa-board.show', $thread));
        $this->assertDatabaseHas('qa_threads', [
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'title' => '二分探索について',
            'status' => QaThreadStatus::Open->value,
        ]);
    }

    public function test_question_requires_published_certification_and_valid_lengths(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $draft = Certification::factory()->draft()->create();

        $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $draft->id,
            'title' => str_repeat('a', 201),
            'body' => str_repeat('b', 5001),
        ])->assertSessionHasErrors(['certification_id', 'title', 'body']);

        $this->assertDatabaseCount('qa_threads', 0);
    }

    public function test_coach_cannot_create_question(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();

        $this->actingAs($coach)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => '質問',
            'body' => '本文',
        ])->assertForbidden();
    }

    public function test_student_can_view_published_question_but_not_archived_question(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $published = QaThread::factory()->create();
        $archived = QaThread::factory()
            ->for(Certification::factory()->archived())
            ->create();

        $this->actingAs($student)->get(route('qa-board.show', $published))->assertOk();
        $this->actingAs($student)->get(route('qa-board.show', $archived))->assertForbidden();
    }

    public function test_admin_can_view_archived_question_in_moderation_screen(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->for(Certification::factory()->archived())->create();

        $this->actingAs($admin)
            ->get(route('admin.qa-board.show', $thread))
            ->assertOk()
            ->assertSee($thread->title);
    }

    public function test_question_and_reply_bodies_are_escaped(): void
    {
        $viewer = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create([
            'title' => '<script>alert("title")</script>',
            'body' => '<img src=x onerror=alert("body")>',
        ]);
        QaReply::factory()->for($thread, 'thread')->create([
            'body' => '<script>alert("reply")</script>',
        ]);

        $this->actingAs($viewer)
            ->get(route('qa-board.show', $thread))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;title&quot;)&lt;/script&gt;', false)
            ->assertSee('&lt;img src=x onerror=alert(&quot;body&quot;)&gt;', false)
            ->assertSee('&lt;script&gt;alert(&quot;reply&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert("reply")</script>', false);
    }

    public function test_author_can_update_question_but_other_student_cannot(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $this->actingAs($author)->patch(route('qa-board.update', $thread), [
            'title' => '更新後タイトル',
            'body' => '更新後本文',
        ])->assertRedirect(route('qa-board.show', $thread));

        $this->actingAs($other)->patch(route('qa-board.update', $thread), [
            'title' => '不正更新',
            'body' => '不正更新',
        ])->assertForbidden();

        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id, 'title' => '更新後タイトル']);
    }

    public function test_author_can_delete_question_when_it_has_no_replies(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $this->actingAs($author)
            ->delete(route('qa-board.destroy', $thread))
            ->assertRedirect(route('qa-board.index'));

        $this->assertSoftDeleted('qa_threads', ['id' => $thread->id]);
    }

    public function test_author_cannot_delete_question_when_it_has_a_reply(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();
        QaReply::factory()->for($thread, 'thread')->create();

        $this->actingAs($author)->delete(route('qa-board.destroy', $thread))->assertForbidden();
        $this->assertNotSoftDeleted('qa_threads', ['id' => $thread->id]);
    }

    public function test_other_student_cannot_delete_unanswered_question(): void
    {
        $other = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($other)->delete(route('qa-board.destroy', $thread))->assertForbidden();
    }

    public function test_student_and_assigned_coach_can_reply(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $thread = QaThread::factory()->for($certification)->create();

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), [
            'body' => '受講生からの回答',
        ])->assertRedirect();

        $this->actingAs($coach)->post(route('qa-board.replies.store', $thread), [
            'body' => 'コーチからの回答',
        ])->assertRedirect();

        $this->assertDatabaseHas('qa_replies', ['user_id' => $student->id, 'body' => '受講生からの回答']);
        $this->assertDatabaseHas('qa_replies', ['user_id' => $coach->id, 'body' => 'コーチからの回答']);
    }

    public function test_unassigned_coach_and_admin_cannot_reply(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($coach)->post(route('qa-board.replies.store', $thread), ['body' => '回答'])
            ->assertForbidden();

        $this->actingAs($admin)->post('/qa-board/'.$thread->id.'/replies', ['body' => '回答'])
            ->assertForbidden();
    }

    public function test_reply_author_can_update_and_delete_reply(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($thread, 'thread')->for($author)->create();

        $this->actingAs($author)->patch(route('qa-board.replies.update', compact('thread', 'reply')), [
            'body' => '更新後の回答',
        ])->assertRedirect();
        $this->assertDatabaseHas('qa_replies', ['id' => $reply->id, 'body' => '更新後の回答']);

        $this->actingAs($author)
            ->delete(route('qa-board.replies.destroy', compact('thread', 'reply')))
            ->assertRedirect();
        $this->assertSoftDeleted('qa_replies', ['id' => $reply->id]);
    }

    public function test_reply_from_another_thread_returns_404(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $otherThread = QaThread::factory()->create();
        $reply = QaReply::factory()->for($otherThread, 'thread')->for($author)->create();

        $this->actingAs($author)
            ->get(route('qa-board.replies.edit', compact('thread', 'reply')))
            ->assertNotFound();
    }

    public function test_replies_are_ordered_by_created_at_then_id(): void
    {
        $viewer = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $createdAt = Carbon::parse('2026-11-15 10:00:00');

        QaReply::factory()->for($thread, 'thread')->create([
            'id' => '01ARZ3NDEKTSV4RRFFQ69G5FAW',
            'body' => '同時刻の後の回答',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        QaReply::factory()->for($thread, 'thread')->create([
            'id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'body' => '同時刻の先の回答',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $this->actingAs($viewer)
            ->get(route('qa-board.show', $thread))
            ->assertSeeInOrder(['同時刻の先の回答', '同時刻の後の回答']);
    }

    public function test_author_can_resolve_and_unresolve_question(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();

        $this->actingAs($author)->post(route('qa-board.resolve', $thread))->assertRedirect();
        $this->assertSame(QaThreadStatus::Resolved, $thread->fresh()->status);
        $this->assertSame($author->id, $thread->fresh()->resolved_by_user_id);

        $this->actingAs($author)->post(route('qa-board.unresolve', $thread))->assertRedirect();
        $this->assertSame(QaThreadStatus::Open, $thread->fresh()->status);
        $this->assertNull($thread->fresh()->resolved_at);
    }

    public function test_index_filters_status_certification_and_keyword(): void
    {
        $viewer = User::factory()->student()->inProgress()->create();
        $targetCertification = Certification::factory()->published()->create();
        $otherCertification = Certification::factory()->published()->create();
        QaThread::factory()->for($targetCertification)->create(['title' => '対象キーワード']);
        QaThread::factory()->for($targetCertification)->resolved()->create(['title' => '対象キーワード']);
        QaThread::factory()->for($otherCertification)->create(['title' => '対象キーワード']);

        $response = $this->actingAs($viewer)->get(route('qa-board.index', [
            'status' => 'unresolved',
            'certification_id' => $targetCertification->id,
            'keyword' => '対象',
        ]));

        $response->assertOk();
        $this->assertSame(1, $response->viewData('threads')->total());
    }
}
