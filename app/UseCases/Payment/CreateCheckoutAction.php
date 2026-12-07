<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Enums\MeetingPackStatus;
use App\Enums\PaymentStatus;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use App\Services\Contracts\StripeGatewayContract;
use App\Services\Stripe\CheckoutSessionResult;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CreateCheckoutAction
{
    public function __construct(private readonly StripeGatewayContract $stripe) {}

    public function __invoke(User $user, string $meetingPackId): CheckoutSessionResult
    {
        $payment = DB::transaction(function () use ($user, $meetingPackId): Payment {
            $pack = MeetingPack::query()->lockForUpdate()->findOrFail($meetingPackId);
            abort_unless($pack->status === MeetingPackStatus::Published, 404);

            return Payment::create([
                'user_id' => $user->id,
                'meeting_pack_id' => $pack->id,
                'status' => PaymentStatus::Pending,
                'meeting_pack_name' => $pack->name,
                'quantity' => $pack->meeting_count,
                'amount' => $pack->price,
                'currency' => 'jpy',
            ])->load('user');
        });

        try {
            $session = $this->stripe->createCheckoutSession($payment);
            $payment->update(['stripe_checkout_session_id' => $session->id]);

            return $session;
        } catch (Throwable $e) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'failure_code' => 'checkout_session_creation_failed',
                'failure_message' => '決済画面を開始できませんでした。',
                'failed_at' => now(),
            ]);

            report($e);
            throw $e;
        }
    }
}
