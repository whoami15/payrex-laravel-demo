<?php

declare(strict_types=1);

use App\Models\ProcessedWebhookEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;

beforeEach(function () {
    Http::preventStrayRequests();
});

it('records a webhook once and runs its listener once when PayRex redelivers it', function () {
    Log::spy();

    $payload = WebhookPayload::make(WebhookEventType::PaymentIntentSucceeded);

    $this->postPayrexWebhook($payload)->assertSuccessful()->assertSee('Webhook handled');
    $this->postPayrexWebhook($payload)->assertSuccessful()->assertSee('Webhook already handled');

    expect(ProcessedWebhookEvent::query()->where('event_id', $payload['id'])->count())->toBe(1);

    Log::shouldHaveReceived('info')
        ->with('Payment intent succeeded', Mockery::on(fn (array $context) => $context['payment_intent_id'] === $payload['data']['id']))
        ->once();
});

it('runs the refund listener', function () {
    Log::spy();

    $payload = WebhookPayload::make(WebhookEventType::RefundCreated);

    $this->postPayrexWebhook($payload)->assertSuccessful();

    Log::shouldHaveReceived('info')
        ->with('Refund created', Mockery::on(fn (array $context) => $context['refund_id'] === $payload['data']['id']))
        ->once();
});
