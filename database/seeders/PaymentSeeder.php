<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Models\MeetingPack;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;

class PaymentSeeder extends Seeder
{
    public function run(): void
    {
        $student = User::query()
            ->where('email', 'student@certify-lms.test')
            ->first();
        $pack = MeetingPack::query()->published()->ordered()->first();

        if ($student === null || $pack === null) {
            $this->command?->warn('PaymentSeeder: 固定受講生または公開中の面談パックがありません。');

            return;
        }

        foreach (PaymentStatus::cases() as $status) {
            $payment = Payment::query()->updateOrCreate([
                'stripe_checkout_session_id' => 'cs_test_seed_'.$status->value,
            ], [
                'user_id' => $student->id,
                'meeting_pack_id' => $pack->id,
                'status' => $status,
                'meeting_pack_name' => $pack->name,
                'quantity' => $pack->meeting_count,
                'amount' => $pack->price,
                'currency' => 'jpy',
                'stripe_payment_intent_id' => $status === PaymentStatus::Succeeded
                    ? 'pi_test_seed_succeeded'
                    : null,
                'completed_at' => $status === PaymentStatus::Succeeded ? now() : null,
                'failed_at' => $status === PaymentStatus::Failed ? now() : null,
                'canceled_at' => $status === PaymentStatus::Canceled ? now() : null,
                'failure_code' => $status === PaymentStatus::Failed ? 'card_declined' : null,
                'failure_message' => $status === PaymentStatus::Failed ? 'カード決済を完了できませんでした。' : null,
            ]);

            if ($status === PaymentStatus::Succeeded) {
                MeetingQuotaTransaction::query()->updateOrCreate([
                    'related_payment_id' => $payment->id,
                ], [
                    'user_id' => $student->id,
                    'type' => MeetingQuotaTransactionType::Purchased,
                    'amount' => $payment->quantity,
                    'note' => $payment->meeting_pack_name,
                    'occurred_at' => now(),
                ]);
            }
        }
    }
}
