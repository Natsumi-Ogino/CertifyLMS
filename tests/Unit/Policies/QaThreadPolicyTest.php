<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Policies\QaThreadPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QaThreadPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_author_can_delete_unanswered_question(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();
        $policy = new QaThreadPolicy;

        $this->assertTrue($policy->delete($author, $thread));
        $this->assertFalse($policy->delete($other, $thread));
    }

    public function test_answered_question_cannot_be_deleted_by_author(): void
    {
        $author = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->for($author)->create();
        QaReply::factory()->for($thread, 'thread')->create();

        $this->assertFalse((new QaThreadPolicy)->delete($author, $thread));
    }

    public function test_admin_can_delete_question_for_moderation(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $thread = QaThread::factory()->create();
        QaReply::factory()->for($thread, 'thread')->create();

        $this->assertTrue((new QaThreadPolicy)->delete($admin, $thread));
    }
}
