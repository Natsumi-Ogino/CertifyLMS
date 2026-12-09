<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Payment;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\StripeWebhookSignature;
use Tests\TestCase;

#[Group('external-api')]
class StripeWebhookControllerTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_signature_secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.webhook_secret' => self::SECRET]);
    }

    public function test_missing_signature_is_rejected(): void
    {
        $payload = $this->payload('evt_missing_signature', 'checkout.session.completed', []);

        $this->call('POST', route('webhooks.stripe'), [], [], [], [], $payload)->assertStatus(400);

        $this->assertDatabaseCount('stripe_webhook_events', 0);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $payload = $this->payload('evt_invalid_signature', 'checkout.session.completed', []);

        $this->call('POST', route('webhooks.stripe'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't=1,v1=invalid',
        ], $payload)
            ->assertStatus(400);

        $this->assertDatabaseCount('stripe_webhook_events', 0);
    }

    public function test_valid_completed_event_succeeds_and_grants_snapshot_quantity_once(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $payment = Payment::factory()->create([
            'user_id' => $student->id,
            'quantity' => 5,
            'amount' => 12000,
            'currency' => 'jpy',
            'stripe_checkout_session_id' => 'cs_test_paid',
        ]);
        $payload = $this->completedPayload('evt_paid', $payment, 'pi_test_paid');

        $this->postSignedWebhook($payload)->assertOk();
        $this->postSignedWebhook($payload)->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertSame('pi_test_paid', $payment->stripe_payment_intent_id);
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'user_id' => $student->id,
            'type' => MeetingQuotaTransactionType::Purchased->value,
            'amount' => 5,
            'related_payment_id' => $payment->id,
        ]);
        $this->assertDatabaseCount('meeting_quota_transactions', 1);
        $this->assertDatabaseCount('stripe_webhook_events', 1);
    }

    public function test_different_success_events_for_same_payment_do_not_double_grant(): void
    {
        $payment = Payment::factory()->create([
            'quantity' => 3,
            'amount' => 7000,
            'stripe_checkout_session_id' => 'cs_test_repeat',
        ]);

        $this->postSignedWebhook($this->completedPayload('evt_first', $payment, 'pi_repeat'))->assertOk();
        $this->postSignedWebhook($this->completedPayload('evt_second', $payment, 'pi_repeat'))->assertOk();

        $this->assertDatabaseCount('meeting_quota_transactions', 1);
        $this->assertDatabaseCount('stripe_webhook_events', 2);
    }

    public function test_tampered_amount_is_rejected_and_nothing_is_granted(): void
    {
        $payment = Payment::factory()->create([
            'amount' => 12000,
            'stripe_checkout_session_id' => 'cs_test_tampered',
        ]);
        $payload = $this->completedPayload('evt_tampered', $payment, 'pi_tampered', 1);

        $this->postSignedWebhook($payload)->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertDatabaseCount('meeting_quota_transactions', 0);
        $this->assertDatabaseCount('stripe_webhook_events', 0);
    }

    public function test_failed_and_expired_events_never_grant_quota(): void
    {
        $failed = Payment::factory()->create(['stripe_checkout_session_id' => 'cs_test_failed']);
        $expired = Payment::factory()->create(['stripe_checkout_session_id' => 'cs_test_expired']);

        $failedPayload = $this->payload('evt_failed', 'payment_intent.payment_failed', [
            'id' => 'pi_test_failed',
            'metadata' => ['payment_id' => $failed->id],
            'last_payment_error' => ['code' => 'card_declined'],
        ]);
        $expiredPayload = $this->payload('evt_expired', 'checkout.session.expired', [
            'id' => 'cs_test_expired',
            'metadata' => ['payment_id' => $expired->id],
        ]);

        $this->postSignedWebhook($failedPayload)->assertOk();
        $this->postSignedWebhook($expiredPayload)->assertOk();

        $this->assertSame(PaymentStatus::Failed, $failed->fresh()->status);
        $this->assertSame(PaymentStatus::Canceled, $expired->fresh()->status);
        $this->assertDatabaseCount('meeting_quota_transactions', 0);
    }

    public function test_unknown_event_is_acknowledged_without_changing_payment(): void
    {
        $payment = Payment::factory()->create();
        $payload = $this->payload('evt_unknown', 'customer.created', [
            'id' => 'cus_test',
            'metadata' => ['payment_id' => $payment->id],
        ]);

        $this->postSignedWebhook($payload)->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertDatabaseCount('meeting_quota_transactions', 0);
        $this->assertDatabaseHas('stripe_webhook_events', ['stripe_event_id' => 'evt_unknown']);
    }

    private function completedPayload(string $eventId, Payment $payment, string $intentId, ?int $amount = null): string
    {
        return $this->payload($eventId, 'checkout.session.completed', [
            'id' => $payment->stripe_checkout_session_id,
            'payment_intent' => $intentId,
            'payment_status' => 'paid',
            'amount_total' => $amount ?? $payment->amount,
            'currency' => $payment->currency,
            'metadata' => ['payment_id' => $payment->id],
        ]);
    }

    /** @param array<string, mixed> $object */
    private function payload(string $eventId, string $type, array $object): string
    {
        return (string) json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $object],
        ], JSON_THROW_ON_ERROR);
    }

    private function postSignedWebhook(string $payload)
    {
        return $this->call('POST', route('webhooks.stripe'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => StripeWebhookSignature::generate($payload, self::SECRET),
        ], $payload);
    }
}
