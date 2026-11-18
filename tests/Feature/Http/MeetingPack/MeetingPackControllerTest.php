<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingPackControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.meeting-packs.index'))->assertRedirect('/login');
    }

    public function test_only_admin_can_access_management_screen(): void
    {
        $plan = MeetingPack::factory()->create();

        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->get(route('admin.meeting-packs.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->coach()->inProgress()->create())
            ->get(route('admin.meeting-packs.show', $plan))
            ->assertForbidden();
    }

    public function test_admin_can_filter_plans_by_keyword_and_status(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->draft()->create(['name' => '特別 3 回パック']);
        MeetingPack::factory()->published()->create(['name' => '特別 5 回パック']);
        MeetingPack::factory()->published()->create(['name' => '通常 5 回パック']);

        $this->actingAs($admin)
            ->get(route('admin.meeting-packs.index', [
                'keyword' => '特別',
                'status' => MeetingPackStatus::Published->value,
            ]))
            ->assertOk()
            ->assertSee('特別 5 回パック')
            ->assertDontSee('特別 3 回パック')
            ->assertDontSee('通常 5 回パック');
    }

    public function test_admin_can_view_plan_details(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = MeetingPack::factory()->create([
            'name' => '詳細確認パック',
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.meeting-packs.show', $plan))
            ->assertOk()
            ->assertSee('詳細確認パック')
            ->assertSee($admin->name);
    }

    public function test_admin_can_create_plan_and_status_is_always_draft(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), [
            ...$this->validPayload(),
            'status' => MeetingPackStatus::Published->value,
        ]);

        $plan = MeetingPack::query()->firstOrFail();
        $response->assertRedirect(route('admin.meeting-packs.show', $plan));
        $this->assertSame(MeetingPackStatus::Draft, $plan->status);
        $this->assertSame($admin->id, $plan->created_by_user_id);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_create_validates_all_business_limits(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), [
            'name' => str_repeat('a', 101),
            'description' => str_repeat('b', 2001),
            'meeting_count' => 101,
            'price' => 1000001,
            'stripe_price_id' => str_repeat('c', 256),
            'sort_order' => -1,
        ])->assertSessionHasErrors([
            'name',
            'description',
            'meeting_count',
            'price',
            'stripe_price_id',
            'sort_order',
        ]);

        $this->assertDatabaseCount('meeting_packs', 0);
    }

    public function test_admin_can_update_basic_fields_without_changing_status_or_creator(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $plan = MeetingPack::factory()->published()->create([
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        $response = $this->actingAs($editor)->patch(
            route('admin.meeting-packs.update', $plan),
            [...$this->validPayload(), 'name' => '更新済みパック', 'status' => MeetingPackStatus::Draft->value],
        );

        $response->assertRedirect(route('admin.meeting-packs.show', $plan));
        $plan->refresh();
        $this->assertSame('更新済みパック', $plan->name);
        $this->assertSame(MeetingPackStatus::Published, $plan->status);
        $this->assertSame($creator->id, $plan->created_by_user_id);
        $this->assertSame($editor->id, $plan->updated_by_user_id);
    }

    public function test_admin_can_follow_complete_status_lifecycle(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = MeetingPack::factory()->draft()->create();

        $this->actingAs($admin)->post(route('admin.meeting-packs.publish', $plan))
            ->assertRedirect(route('admin.meeting-packs.show', $plan));
        $this->assertSame(MeetingPackStatus::Published, $plan->refresh()->status);

        $this->actingAs($admin)->post(route('admin.meeting-packs.archive', $plan))
            ->assertRedirect(route('admin.meeting-packs.show', $plan));
        $this->assertSame(MeetingPackStatus::Archived, $plan->refresh()->status);

        $this->actingAs($admin)->post(route('admin.meeting-packs.unarchive', $plan))
            ->assertRedirect(route('admin.meeting-packs.show', $plan));
        $this->assertSame(MeetingPackStatus::Draft, $plan->refresh()->status);
    }

    public function test_invalid_status_transitions_return_conflict(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = MeetingPack::factory()->draft()->create();
        $published = MeetingPack::factory()->published()->create();
        $archived = MeetingPack::factory()->archived()->create();

        $this->actingAs($admin)->postJson(route('admin.meeting-packs.archive', $draft))->assertConflict();
        $this->actingAs($admin)->postJson(route('admin.meeting-packs.unarchive', $published))->assertConflict();
        $this->actingAs($admin)->postJson(route('admin.meeting-packs.publish', $archived))->assertConflict();
    }

    public function test_draft_and_archived_plans_without_purchases_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = MeetingPack::factory()->draft()->create();
        $archived = MeetingPack::factory()->archived()->create();

        $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $draft))
            ->assertRedirect(route('admin.meeting-packs.index'));
        $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $archived))
            ->assertRedirect(route('admin.meeting-packs.index'));

        $this->assertDatabaseMissing('meeting_packs', ['id' => $draft->id]);
        $this->assertDatabaseMissing('meeting_packs', ['id' => $archived->id]);
    }

    public function test_published_plan_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = MeetingPack::factory()->published()->create();

        $this->actingAs($admin)
            ->deleteJson(route('admin.meeting-packs.destroy', $plan))
            ->assertConflict();

        $this->assertDatabaseHas('meeting_packs', ['id' => $plan->id]);
    }

    /** @return array<string, int|string|null> */
    private function validPayload(): array
    {
        return [
            'name' => '面談 5 回パック',
            'description' => '追加面談用のパックです。',
            'meeting_count' => 5,
            'price' => 15000,
            'stripe_price_id' => null,
            'sort_order' => 10,
        ];
    }
}
