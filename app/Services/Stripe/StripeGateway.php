<?php

declare(strict_types=1);

namespace App\Services\Stripe;

use App\Models\Payment;
use App\Services\Contracts\StripeGatewayContract;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Stripe\StripeClient;

final class StripeGateway implements StripeGatewayContract
{
    public function createCheckoutSession(Payment $payment): CheckoutSessionResult
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new RuntimeException('Stripe決済設定が未設定です。');
        }

        $metadata = ['payment_id' => $payment->id];
        $session = (new StripeClient($secret))->checkout->sessions->create([
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'client_reference_id' => $payment->id,
            'customer_email' => $payment->user->email,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'jpy',
                    'unit_amount' => $payment->amount,
                    'product_data' => [
                        'name' => $payment->meeting_pack_name,
                        'description' => $payment->quantity.'回分の追加面談',
                    ],
                ],
            ]],
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'success_url' => route('meeting-quota.checkout.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => URL::temporarySignedRoute(
                'meeting-quota.checkout.cancel',
                now()->addHours(24),
                ['payment' => $payment],
            ),
        ], [
            'idempotency_key' => 'meeting-quota-checkout-'.$payment->id,
        ]);

        if (! is_string($session->id) || ! is_string($session->url) || $session->url === '') {
            throw new RuntimeException('Stripe決済画面を開始できませんでした。');
        }

        return new CheckoutSessionResult($session->id, $session->url);
    }
}
