<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Support\Facades\Log;
use LegionHQ\LaravelPayrex\Events\RefundCreated;

/**
 * Webhook listeners must always be idempotent: cache clears, queued retries, or
 * dashboard resends can deliver the same event more than once.
 */
class HandleRefundCreated
{
    public function handle(RefundCreated $event): void
    {
        $refund = $event->data();

        Log::info('Refund created', [
            'event_id' => $event->id(),
            'refund_id' => $refund->id,
            'payment_id' => $refund->paymentId,
            'amount' => $refund->amount,
            'status' => $refund->status?->value,
        ]);
    }
}
