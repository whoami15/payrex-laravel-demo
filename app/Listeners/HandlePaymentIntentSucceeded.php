<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Support\Facades\Log;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;

/**
 * Webhook listeners must always be idempotent: cache clears, queued retries, or
 * dashboard resends can deliver the same event more than once.
 */
class HandlePaymentIntentSucceeded
{
    public function handle(PaymentIntentSucceeded $event): void
    {
        $paymentIntent = $event->data();

        Log::info('Payment intent succeeded', [
            'event_id' => $event->id(),
            'payment_intent_id' => $paymentIntent->id,
            'payment_id' => $paymentIntent->latestPaymentId,
            'amount_received' => $paymentIntent->amountReceived,
            'currency' => $paymentIntent->currency,
            'customer_id' => $paymentIntent->customerId,
        ]);
    }
}
