<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

final class CancelCheckoutAction
{
    public function __invoke(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status !== PaymentStatus::Pending) {
                return;
            }

            $locked->update([
                'status' => PaymentStatus::Canceled,
                'canceled_at' => now(),
            ]);
        });
    }
}
