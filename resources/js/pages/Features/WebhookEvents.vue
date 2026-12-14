<script setup>
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import CodeBlock from '@/components/CodeBlock.vue';
import EventBadge from '@/components/EventBadge.vue';
import FeatureHeader from '@/components/FeatureHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps({
    eventTypes: { type: Array, required: true },
});

const breadcrumbs = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Feature Showcase' },
    { title: 'Webhook Events' },
];

const grouped = computed(() => {
    const groups = {};
    for (const event of props.eventTypes) {
        const resource = event.value.split('.')[0];
        if (!groups[resource]) groups[resource] = [];
        groups[resource].push(event);
    }
    return groups;
});

const resourceLabels = {
    payment_intent: 'Payment Intents',
    payment: 'Payments',
    setup_intent: 'Setup Intents',
    cash_balance: 'Cash Balance',
    checkout_session: 'Checkout Sessions',
    payout: 'Payouts',
    refund: 'Refunds',
    billing_statement: 'Billing Statements',
    billing_statement_line_item: 'Line Items',
};
</script>

<template>
    <Head title="Webhook Events" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="page-enter flex flex-1 flex-col gap-6 p-4">
            <FeatureHeader
                title="Webhook Events"
                docs="guide/webhooks"
                controller="app/Http/Controllers/Feature/WebhookEventsController.php"
            >
                The package dispatches typed Laravel events for each webhook,
                making it easy to react to PayRex events in your application.
                PayRex deliveries of an event that was already handled are
                skipped. When a listener throws, the next delivery runs every
                listener again.
            </FeatureHeader>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div class="space-y-6">
                    <Card>
                        <CardHeader>
                            <div class="flex items-center justify-between">
                                <CardTitle class="text-sm font-medium">
                                    Available Event Types
                                </CardTitle>
                                <Badge variant="secondary">
                                    {{ eventTypes.length }} events
                                </Badge>
                            </div>
                        </CardHeader>
                        <CardContent class="space-y-5">
                            <div
                                v-for="(events, resource) in grouped"
                                :key="resource"
                            >
                                <p
                                    class="mb-2 text-xs font-medium tracking-wider text-muted-foreground uppercase"
                                >
                                    {{ resourceLabels[resource] || resource }}
                                </p>
                                <div class="space-y-1">
                                    <div
                                        v-for="event in events"
                                        :key="event.value"
                                        class="rounded-md px-2 py-1.5"
                                    >
                                        <div
                                            class="flex items-center justify-between gap-2"
                                        >
                                            <EventBadge :event="event.value" />
                                            <code
                                                class="hidden truncate text-xs text-muted-foreground xl:block"
                                            >
                                                {{ event.event_class }}
                                            </code>
                                        </div>
                                        <code
                                            class="mt-0.5 inline-block max-w-full truncate text-xs text-muted-foreground xl:hidden"
                                        >
                                            {{ event.event_class }}
                                        </code>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div class="space-y-4">
                    <CodeBlock
                        title="Webhook Setup"
                        lang="bash"
                        code="
# .env: the secret shown when you create the webhook
# endpoint. Setting it turns on the built-in route.
PAYREX_WEBHOOK_SECRET=whsk_...

# The package auto-registers a POST route at:
# POST /payrex/webhook
#
# It verifies the signature, then dispatches
# events for your listeners.
                    "
                    />

                    <CodeBlock
                        title="Listening to Events"
                        code="
// AppServiceProvider::boot(), or a listener class in app/Listeners
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;

// A specific event: data() returns a PaymentIntent
Event::listen(function (PaymentIntentSucceeded $event) {
    $paymentIntent = $event->data();
    $paymentId = $paymentIntent->latestPaymentId;

    // One query: a repeated webhook finds the order already paid
    $updated = Order::query()
        ->whereKey($paymentIntent->metadata('order_id'))
        ->where('status', 'pending')
        ->where('total', $paymentIntent->amountReceived)
        ->update(['status' => 'paid', 'payment_id' => $paymentId]);

    if ($updated === 1) {
        return;
    }

    // The customer paid, but the order was canceled or changed
    if (! Order::query()->where('payment_id', $paymentId)->exists()) {
        report(&quot;Payment {$paymentId} matches no pending order.&quot;);
    }
});

// Every event also has these
Event::listen(function (PaymentIntentSucceeded $event) {
    $event->id();                 // 'evt_...'
    $event->createdAt();          // CarbonImmutable (UTC)
    $event->previousAttributes(); // ['status' => '...']
});

// Every webhook, before the typed event
Event::listen(function (WebhookReceived $event) {
    Log::info('Webhook received', [
        'type' => $event->eventType()?->value,
        'livemode' => $event->isLiveMode(),
    ]);
});
                    "
                    />

                    <CodeBlock
                        title="Queued Listeners"
                        code="
// PayRex waits while your listeners run. Put a slow one on the
// queue: when it fails, Laravel retries this listener alone.
use Illuminate\Contracts\Queue\ShouldQueue;
use LegionHQ\LaravelPayrex\Events\PayoutDeposited;

final class ReconcilePayout implements ShouldQueue
{
    public int $tries = 3;

    public int $backoff = 60;

    public function handle(PayoutDeposited $event): void
    {
        // Retrieve the payout's transactions and mark its orders
    }
}
                    "
                    />

                    <CodeBlock
                        title="Duplicate Deliveries"
                        code="
// PayRex delivers an event again when it gets no 2xx response.
// The built-in route remembers a handled event for 4 days and
// answers a repeat with 200, without running your listeners.

// Building your own controller with constructEvent()?
// Claim the event ID yourself:
use Illuminate\Support\Facades\Cache;
use Throwable;

$event = Payrex::constructEvent(
    payload: $request->getContent(),
    signatureHeader: (string) $request->header('Payrex-Signature'),
);
$key = 'payrex:webhook:'.$event->id();

if (! Cache::add($key, true, now()->addDays(4))) {
    return response('Already handled');
}

try {
    // handle the event
} catch (Throwable $exception) {
    Cache::forget($key);

    throw $exception;
}
                    "
                    />

                    <CodeBlock
                        title="Test Webhooks Locally"
                        lang="bash"
                        code="
# Dispatch a webhook event built from real PayRex payloads
php artisan payrex:webhook-test payment_intent.succeeded

# List all webhook endpoints
php artisan payrex:webhook-list
                    "
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
