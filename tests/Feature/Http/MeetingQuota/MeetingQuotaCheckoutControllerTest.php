<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingQuota;

use App\Enums\PaymentStatus;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use App\Services\Contracts\StripeGatewayContract;
use App\Services\Stripe\CheckoutSessionResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class MeetingQuotaCheckoutControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_in_progress_student_can_open_checkout(): void
    {
        $this->get(route('meeting-quota.checkout.select'))->assertRedirect('/login');

        $this->actingAs(User::factory()->coach()->inProgress()->create())
            ->get(route('meeting-quota.checkout.select'))
            ->assertForbidden();

        $this->actingAs(User::factory()->student()->graduated()->create())
            ->get(route('meeting-quota.checkout.select'))
            ->assertForbidden();

        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->get(route('meeting-quota.checkout.select'))
            ->assertOk();
    }

    public function test_checkout_lists_only_published_packs(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        MeetingPack::factory()->published()->create(['name' => '公開パック']);
        MeetingPack::factory()->draft()->create(['name' => '下書きパック']);
        MeetingPack::factory()->archived()->create(['name' => '終了パック']);

        $this->actingAs($student)
            ->get(route('meeting-quota.checkout.select'))
            ->assertOk()
            ->assertSee('公開パック')
            ->assertDontSee('下書きパック')
            ->assertDontSee('終了パック');
    }

    public function test_create_uses_server_side_pack_snapshot_and_redirects_to_stripe(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $pack = MeetingPack::factory()->published()->create([
            'name' => '安全な5回パック',
            'meeting_count' => 5,
            'price' => 12000,
        ]);
        $this->fakeStripeGateway();

        $this->actingAs($student)->post(route('meeting-quota.checkout.create'), [
            'meeting_pack_id' => $pack->id,
            'amount' => 1,
            'quantity' => 999,
        ])->assertRedirect('https://checkout.stripe.test/session');

        $this->assertDatabaseHas('payments', [
            'user_id' => $student->id,
            'meeting_pack_id' => $pack->id,
            'status' => PaymentStatus::Pending->value,
            'meeting_pack_name' => '安全な5回パック',
            'quantity' => 5,
            'amount' => 12000,
            'currency' => 'jpy',
            'stripe_checkout_session_id' => 'cs_test_checkout',
        ]);
    }

    public function test_unpublished_pack_cannot_be_purchased_by_direct_post(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $pack = MeetingPack::factory()->draft()->create();
        $this->fakeStripeGateway();

        $this->actingAs($student)
            ->post(route('meeting-quota.checkout.create'), ['meeting_pack_id' => $pack->id])
            ->assertSessionHasErrors('meeting_pack_id');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_success_url_does_not_grant_quota(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $payment = Payment::factory()->create([
            'user_id' => $student->id,
            'stripe_checkout_session_id' => 'cs_test_success',
        ]);

        $this->actingAs($student)
            ->get(route('meeting-quota.checkout.success', ['session_id' => 'cs_test_success']))
            ->assertOk();

        $this->assertDatabaseCount('meeting_quota_transactions', 0);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_student_cannot_view_another_students_success_page(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        Payment::factory()->create([
            'user_id' => $owner->id,
            'stripe_checkout_session_id' => 'cs_test_private',
        ]);

        $this->actingAs($other)
            ->get(route('meeting-quota.checkout.success', ['session_id' => 'cs_test_private']))
            ->assertNotFound();
    }

    public function test_signed_cancel_marks_only_owners_pending_payment_canceled_without_quota(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $payment = Payment::factory()->create(['user_id' => $student->id]);
        $url = URL::temporarySignedRoute(
            'meeting-quota.checkout.cancel',
            now()->addMinute(),
            ['payment' => $payment],
        );

        $this->actingAs($student)->get($url)->assertRedirect(route('meeting-quota.checkout.select'));

        $this->assertSame(PaymentStatus::Canceled, $payment->fresh()->status);
        $this->assertDatabaseCount('meeting_quota_transactions', 0);
    }

    private function fakeStripeGateway(): void
    {
        $this->app->instance(StripeGatewayContract::class, new class implements StripeGatewayContract
        {
            public function createCheckoutSession(Payment $payment): CheckoutSessionResult
            {
                return new CheckoutSessionResult('cs_test_checkout', 'https://checkout.stripe.test/session');
            }
        });
    }
}
