<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Jobs\DispatchAnnouncementNotificationsJob;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AnnouncementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_queues_one_background_job_instead_of_scanning_recipients_in_request(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $students = User::factory()->count(3)->student()->inProgress()->create();

        foreach ($students as $student) {
            Enrollment::factory()->for($student)->for($certification)->learning()->create();
        }

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '非同期配信のお知らせ',
            'body' => 'リクエストでは配信処理を実行しません。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ])->assertSessionHas('success', 'お知らせの配信を受け付けました。');

        $announcement = Announcement::query()->sole();
        Queue::assertPushed(
            DispatchAnnouncementNotificationsJob::class,
            fn (DispatchAnnouncementNotificationsJob $job): bool => $job->announcement->is($announcement)
                && $job->afterCommit,
        );
        Queue::assertPushed(DispatchAnnouncementNotificationsJob::class, 1);
        $this->assertSame(0, $announcement->dispatched_count);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_only_admin_can_access_management_pages(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->get(route('admin.announcements.index'))->assertRedirect(route('login'));
        $this->actingAs($student)->get(route('admin.announcements.index'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.announcements.create'))->assertForbidden();
    }

    public function test_create_page_lists_only_students_and_certifications_with_learning_enrollment(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $learningCertification = Certification::factory()->published()->create(['name' => '配信対象資格']);
        $passedCertification = Certification::factory()->published()->create(['name' => '対象外資格']);
        $learningStudent = User::factory()->student()->inProgress()->create(['name' => '配信対象受講生']);
        $passedStudent = User::factory()->student()->inProgress()->create(['name' => '対象外受講生']);
        Enrollment::factory()->for($learningStudent)->for($learningCertification)->learning()->create();
        Enrollment::factory()->for($passedStudent)->for($passedCertification)->passed()->create();

        $this->actingAs($admin)
            ->get(route('admin.announcements.create'))
            ->assertOk()
            ->assertSee('配信対象資格')
            ->assertSee('配信対象受講生')
            ->assertDontSee('対象外資格')
            ->assertDontSee('対象外受講生');
    }

    public function test_all_students_target_delivers_once_only_to_students_with_learning_enrollment(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->inProgress()->create();
        $firstCertification = Certification::factory()->published()->create();
        $secondCertification = Certification::factory()->published()->create();
        $eligible = User::factory()->student()->inProgress()->create();
        $alsoEligible = User::factory()->student()->inProgress()->create();
        $passedOnly = User::factory()->student()->inProgress()->create();
        $failedOnly = User::factory()->student()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();

        Enrollment::factory()->for($eligible)->for($firstCertification)->learning()->create();
        Enrollment::factory()->for($eligible)->for($secondCertification)->learning()->create();
        Enrollment::factory()->for($alsoEligible)->for($firstCertification)->learning()->create();
        Enrollment::factory()->for($passedOnly)->for($firstCertification)->passed()->create();
        Enrollment::factory()->for($failedOnly)->for($firstCertification)->failed()->create();
        Enrollment::factory()->for($graduated)->for($firstCertification)->learning()->create();

        $response = $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '全受講生向けのお知らせ',
            'body' => "本文1行目\n本文2行目",
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ]);

        $announcement = Announcement::query()->sole();
        $response->assertRedirect(route('admin.announcements.show', $announcement));
        $response->assertSessionHas('success');
        $this->assertSame(2, $announcement->dispatched_count);
        $this->assertSame(1, $eligible->notifications()->count());
        $this->assertSame(1, $alsoEligible->notifications()->count());
        $this->assertSame(0, $passedOnly->notifications()->count());
        $this->assertSame(0, $failedOnly->notifications()->count());
        $this->assertSame(0, $graduated->notifications()->count());
        $this->assertSame('admin_announcement', $eligible->notifications()->first()->data['notification_type']);
        $this->assertSame("本文1行目\n本文2行目", $eligible->notifications()->first()->data['body']);
    }

    public function test_certification_target_delivers_only_to_learning_students_of_selected_certification(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->inProgress()->create();
        $targetCertification = Certification::factory()->published()->create();
        $otherCertification = Certification::factory()->published()->create();
        $targetStudent = User::factory()->student()->inProgress()->create();
        $otherStudent = User::factory()->student()->inProgress()->create();
        $passedStudent = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($targetStudent)->for($targetCertification)->learning()->create();
        Enrollment::factory()->for($otherStudent)->for($otherCertification)->learning()->create();
        Enrollment::factory()->for($passedStudent)->for($targetCertification)->passed()->create();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '資格指定のお知らせ',
            'body' => '資格指定本文',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $targetCertification->id,
        ])->assertSessionHasNoErrors();

        $announcement = Announcement::query()->sole();
        $this->assertSame($targetCertification->id, $announcement->target_certification_id);
        $this->assertSame(1, $announcement->dispatched_count);
        $this->assertSame(1, $targetStudent->notifications()->count());
        $this->assertSame(0, $otherStudent->notifications()->count());
        $this->assertSame(0, $passedStudent->notifications()->count());
    }

    public function test_user_target_delivers_only_to_selected_eligible_student(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $targetStudent = User::factory()->student()->inProgress()->create();
        $otherStudent = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($targetStudent)->for($certification)->learning()->create();
        Enrollment::factory()->for($otherStudent)->for($certification)->learning()->create();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '個別のお知らせ',
            'body' => '個別本文',
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $targetStudent->id,
        ])->assertSessionHasNoErrors();

        $announcement = Announcement::query()->sole();
        $this->assertSame($targetStudent->id, $announcement->target_user_id);
        $this->assertSame(1, $announcement->dispatched_count);
        $this->assertSame(1, $targetStudent->notifications()->count());
        $this->assertSame(0, $otherStudent->notifications()->count());
    }

    public function test_target_fields_are_conditionally_required_and_unrelated_ids_are_prohibited(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($admin)->from(route('admin.announcements.create'))->post(
            route('admin.announcements.store'),
            [
                'title' => '不正な入力',
                'body' => '本文',
                'target_type' => AnnouncementTargetType::AllStudents->value,
                'target_certification_id' => $certification->id,
                'target_user_id' => $student->id,
            ],
        )->assertSessionHasErrors(['target_certification_id', 'target_user_id']);

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_target_field_validation_messages_do_not_expose_internal_values(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '資格指定のお知らせ',
            'body' => '本文',
            'target_type' => AnnouncementTargetType::Certification->value,
        ])->assertSessionHasErrors([
            'target_certification_id' => '対象資格を選択してください。',
        ]);

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '個別のお知らせ',
            'body' => '本文',
            'target_type' => AnnouncementTargetType::User->value,
        ])->assertSessionHasErrors([
            'target_user_id' => '対象受講生を選択してください。',
        ]);

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_user_target_rejects_student_without_learning_enrollment(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $passedStudent = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($passedStudent)->for($certification)->passed()->create();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '対象外ユーザー',
            'body' => '本文',
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $passedStudent->id,
        ])->assertSessionHasErrors(['target_user_id']);

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_admin_can_view_history_and_detail_but_student_cannot(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();
        $announcement = Announcement::factory()->for($admin, 'createdBy')->create([
            'title' => '履歴確認タイトル',
            'body' => '履歴確認本文',
            'dispatched_count' => 3,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('履歴確認タイトル');
        $this->actingAs($admin)
            ->get(route('admin.announcements.show', $announcement))
            ->assertOk()
            ->assertSee('履歴確認本文');
        $this->actingAs($student)
            ->get(route('admin.announcements.show', $announcement))
            ->assertForbidden();
    }

    public function test_recipient_can_click_announcement_notification_and_read_full_body(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $student = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($student)->for($certification)->learning()->create();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '詳細表示のお知らせ',
            'body' => '通知詳細で確認する本文全文です。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $student->id,
        ]);

        $notification = $student->notifications()->sole();
        $this->actingAs($student)
            ->post(route('notifications.markAsRead', $notification))
            ->assertRedirect(route('notifications.show', $notification));
        $this->actingAs($student)
            ->get(route('notifications.show', $notification))
            ->assertOk()
            ->assertSee('詳細表示のお知らせ')
            ->assertSee('通知詳細で確認する本文全文です。');
        $this->assertNotNull($notification->fresh()->read_at);
    }
}
