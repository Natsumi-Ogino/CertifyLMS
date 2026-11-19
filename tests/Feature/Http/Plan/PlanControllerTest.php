<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlanLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.plans.index'))->assertRedirect('/login');
    }

    public function test_student_and_coach_cannot_access_plan_management(): void
    {
        $plan = Plan::factory()->create();

        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->get(route('admin.plans.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->coach()->inProgress()->create())
            ->get(route('admin.plans.show', $plan))
            ->assertForbidden();
    }

    public function test_admin_can_filter_plans_by_keyword_and_status(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->draft()->create(['name' => '特別短期プラン']);
        Plan::factory()->published()->create(['name' => '特別長期プラン']);
        Plan::factory()->published()->create(['name' => '通常長期プラン']);

        $this->actingAs($admin)
            ->get(route('admin.plans.index', [
                'keyword' => '特別',
                'status' => PlanStatus::Published->value,
            ]))
            ->assertOk()
            ->assertSee('特別長期プラン')
            ->assertDontSee('特別短期プラン')
            ->assertDontSee('通常長期プラン');
    }

    public function test_index_is_paginated_by_twenty_plans(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->count(21)->create();

        $this->actingAs($admin)
            ->get(route('admin.plans.index'))
            ->assertOk()
            ->assertViewHas('plans', function ($plans): bool {
                return $plans->perPage() === 20
                    && $plans->total() === 21
                    && $plans->count() === 20;
            });
    }

    public function test_index_counts_only_in_progress_students_using_the_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create(['name' => '集計確認プラン']);

        User::factory()->student()->inProgress()->withPlan($plan)->count(2)->create();
        User::factory()->student()->invited()->withPlan($plan)->create();
        User::factory()->student()->graduated()->withPlan($plan)->create();
        User::factory()->student()->withdrawn()->withPlan($plan)->create();
        User::factory()->coach()->inProgress()->withPlan($plan)->create();

        $this->actingAs($admin)
            ->get(route('admin.plans.index'))
            ->assertOk()
            ->assertViewHas('plans', function ($plans): bool {
                return $plans->first()->users_count === 2;
            });
    }

    public function test_admin_can_view_plan_details_and_related_metadata(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->inProgress()->create(['name' => '詳細確認受講生']);
        $plan = Plan::factory()->create([
            'name' => '詳細確認プラン',
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);
        $student->update(['plan_id' => $plan->id]);

        $this->actingAs($admin)
            ->get(route('admin.plans.show', $plan))
            ->assertOk()
            ->assertSee('詳細確認プラン')
            ->assertSee('詳細確認受講生')
            ->assertSee($admin->name);
    }

    public function test_admin_can_create_plan_and_status_is_always_draft(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.store'), [
            ...$this->validPayload(),
            'status' => PlanStatus::Published->value,
        ]);

        $plan = Plan::query()->firstOrFail();
        $response->assertRedirect(route('admin.plans.show', $plan));
        $this->assertSame(PlanStatus::Draft, $plan->status);
        $this->assertSame($admin->id, $plan->created_by_user_id);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_create_validates_all_business_limits(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => str_repeat('a', 101),
            'description' => str_repeat('b', 2001),
            'duration_days' => 3651,
            'default_meeting_quota' => 1001,
            'sort_order' => 65536,
        ])->assertSessionHasErrors([
            'name',
            'description',
            'duration_days',
            'default_meeting_quota',
            'sort_order',
        ]);

        $this->assertDatabaseCount('plans', 0);
    }

    public function test_minimum_business_values_are_accepted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.store'), [
            ...$this->validPayload(),
            'duration_days' => 1,
            'default_meeting_quota' => 0,
            'sort_order' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('plans', [
            'duration_days' => 1,
            'default_meeting_quota' => 0,
            'sort_order' => 0,
        ]);
    }

    public function test_admin_can_update_basic_fields_without_changing_status_or_creator(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create([
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        $response = $this->actingAs($editor)->put(
            route('admin.plans.update', $plan),
            [...$this->validPayload(), 'name' => '更新済みプラン', 'status' => PlanStatus::Draft->value],
        );

        $response->assertRedirect(route('admin.plans.show', $plan));
        $plan->refresh();
        $this->assertSame('更新済みプラン', $plan->name);
        $this->assertSame(PlanStatus::Published, $plan->status);
        $this->assertSame($creator->id, $plan->created_by_user_id);
        $this->assertSame($editor->id, $plan->updated_by_user_id);
    }

    public function test_admin_can_follow_complete_status_lifecycle(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $this->actingAs($admin)->post(route('admin.plans.publish', $plan))
            ->assertRedirect(route('admin.plans.show', $plan));
        $this->assertSame(PlanStatus::Published, $plan->refresh()->status);

        $this->actingAs($admin)->post(route('admin.plans.archive', $plan))
            ->assertRedirect(route('admin.plans.show', $plan));
        $this->assertSame(PlanStatus::Archived, $plan->refresh()->status);

        $this->actingAs($admin)->post(route('admin.plans.unarchive', $plan))
            ->assertRedirect(route('admin.plans.show', $plan));
        $this->assertSame(PlanStatus::Draft, $plan->refresh()->status);
    }

    public function test_invalid_status_transitions_return_conflict(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = Plan::factory()->draft()->create();
        $published = Plan::factory()->published()->create();
        $archived = Plan::factory()->archived()->create();

        $this->actingAs($admin)->postJson(route('admin.plans.archive', $draft))->assertConflict();
        $this->actingAs($admin)->postJson(route('admin.plans.unarchive', $published))->assertConflict();
        $this->actingAs($admin)->postJson(route('admin.plans.publish', $archived))->assertConflict();
    }

    public function test_only_unreferenced_draft_plan_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $this->actingAs($admin)->delete(route('admin.plans.destroy', $plan))
            ->assertRedirect(route('admin.plans.index'));

        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    public function test_published_and_archived_plans_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $published = Plan::factory()->published()->create();
        $archived = Plan::factory()->archived()->create();

        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $published))->assertConflict();
        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $archived))->assertConflict();

        $this->assertDatabaseHas('plans', ['id' => $published->id]);
        $this->assertDatabaseHas('plans', ['id' => $archived->id]);
    }

    public function test_plan_referenced_by_user_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();
        User::factory()->student()->inProgress()->withPlan($plan)->create();

        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $plan))->assertConflict();

        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_plan_referenced_only_by_history_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();
        UserPlanLog::factory()->create(['plan_id' => $plan->id]);

        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $plan))->assertConflict();

        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_archiving_removes_plan_from_published_choices_without_breaking_existing_reference(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create();
        $student = User::factory()->student()->inProgress()->withPlan($plan)->create();

        $this->actingAs($admin)->post(route('admin.plans.archive', $plan));

        $this->assertFalse(Plan::query()->published()->whereKey($plan->id)->exists());
        $this->assertSame($plan->id, $student->fresh()->plan_id);
    }

    public function test_status_lifecycle_controls_actual_invitation_plan_options(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create(['name' => '招待候補表示確認プラン']);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('招待候補表示確認プラン');

        $this->actingAs($admin)->post(route('admin.plans.publish', $plan));

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('招待候補表示確認プラン');

        $this->actingAs($admin)->post(route('admin.plans.archive', $plan));

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('招待候補表示確認プラン');
    }

    /** @return array<string, int|string|null> */
    private function validPayload(): array
    {
        return [
            'name' => '3 ヶ月プラン 12 回',
            'description' => '標準的な受講プランです。',
            'duration_days' => 90,
            'default_meeting_quota' => 12,
            'sort_order' => 10,
        ];
    }
}
