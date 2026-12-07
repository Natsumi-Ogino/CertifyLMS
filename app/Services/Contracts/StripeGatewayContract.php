<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Payment;
use App\Services\Stripe\CheckoutSessionResult;

interface StripeGatewayContract
{
    public function createCheckoutSession(Payment $payment): CheckoutSessionResult;
}
