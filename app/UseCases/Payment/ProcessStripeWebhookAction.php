<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use App\Models\StripeWebhookEvent;
use Illuminate\Support\Facades\DB;
use Stripe\Event;
use Stripe\StripeObject;
use UnexpectedValueException;

final class ProcessStripeWebhookAction
{
    public function __invoke(Event $event): void
    {
        DB::transaction(function () use ($event): void {
            $record = StripeWebhookEvent::query()->firstOrCreate(
                ['stripe_event_id' => $event->id],
                ['event_type' => $event->type, 'processed_at' => now()],
            );
            if (! $record->wasRecentlyCreated) {
                return;
            }

            $object = $event->data->object;
            $paymentId = $this->paymentId($object);
            if ($paymentId === null) {
                return;
            }

            $payment = Payment::query()->lockForUpdate()->find($paymentId);
            if ($payment === null) {
                return;
            }

            $record->update(['payment_id' => $payment->id]);

            match ($event->type) {
                'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->succeed($payment, $object),
                'checkout.session.async_payment_failed', 'payment_intent.payment_failed' => $this->fail($payment, $object),
                'checkout.session.expired' => $this->cancel($payment),
                default => null,
            };
        }, 3);
    }

    private function succeed(Payment $payment, StripeObject $object): void
    {
        if ($payment->status === PaymentStatus::Succeeded) {
            return;
        }

        $sessionId = (string) ($object->id ?? '');
        $amount = (int) ($object->amount_total ?? -1);
        $currency = strtolower((string) ($object->currency ?? ''));
        $paymentStatus = (string) ($object->payment_status ?? '');

        if ($sessionId !== $payment->stripe_checkout_session_id
            || $amount !== $payment->amount
            || $currency !== $payment->currency
            || $paymentStatus !== 'paid') {
            throw new UnexpectedValueException('Stripe決済情報が購入記録と一致しません。');
        }

        $payment->update([
            'status' => PaymentStatus::Succeeded,
            'stripe_payment_intent_id' => $this->objectId($object->payment_intent ?? null),
            'failure_code' => null,
            'failure_message' => null,
            'completed_at' => now(),
            'failed_at' => null,
            'canceled_at' => null,
        ]);

        MeetingQuotaTransaction::query()->firstOrCreate(
            ['related_payment_id' => $payment->id],
            [
                'user_id' => $payment->user_id,
                'type' => MeetingQuotaTransactionType::Purchased,
                'amount' => $payment->quantity,
                'note' => $payment->meeting_pack_name,
                'occurred_at' => now(),
            ],
        );
    }

    private function fail(Payment $payment, StripeObject $object): void
    {
        if ($payment->status === PaymentStatus::Succeeded) {
            return;
        }

        $error = $object->last_payment_error ?? null;
        $payment->update([
            'status' => PaymentStatus::Failed,
            'stripe_payment_intent_id' => $this->objectId($object->payment_intent ?? $object->id ?? null),
            'failure_code' => is_object($error) ? (string) ($error->code ?? 'payment_failed') : 'payment_failed',
            'failure_message' => 'カード決済を完了できませんでした。',
            'failed_at' => now(),
        ]);
    }

    private function cancel(Payment $payment): void
    {
        if ($payment->status === PaymentStatus::Succeeded) {
            return;
        }

        $payment->update([
            'status' => PaymentStatus::Canceled,
            'canceled_at' => now(),
        ]);
    }

    private function paymentId(StripeObject $object): ?string
    {
        $metadata = $object->metadata ?? null;
        $id = is_object($metadata) ? ($metadata->payment_id ?? null) : null;
        if (! is_string($id) || $id === '') {
            $id = $object->client_reference_id ?? null;
        }

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function objectId(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value !== '' ? $value : null;
        }

        if (is_object($value) && isset($value->id) && is_string($value->id)) {
            return $value->id;
        }

        return null;
    }
}
