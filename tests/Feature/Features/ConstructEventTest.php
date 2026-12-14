<?php

declare(strict_types=1);

use App\Models\ProcessedWebhookEvent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->actingAs(User::factory()->create());
});

it('generates a valid signature and verifies a payload without polluting processed_webhook_events', function () {
    $payload = json_encode(WebhookPayload::make(WebhookEventType::PaymentIntentSucceeded), JSON_THROW_ON_ERROR);
    $secret = 'whsk_test_sandbox';

    $signature = $this->postJson('/features/construct-event/generate-signature', [
        'payload' => $payload,
        'secret' => $secret,
    ])->assertSuccessful()->json('signature');

    $this->postJson('/features/construct-event/verify', [
        'payload' => $payload,
        'signature' => $signature,
        'secret' => $secret,
    ])->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('event_type', 'payment_intent.succeeded')
        ->assertJsonPath('data_type', 'PaymentIntent');

    expect(ProcessedWebhookEvent::query()->count())->toBe(0);
});

it('returns WebhookVerificationException when signature is invalid', function () {
    $this->postJson('/features/construct-event/verify', [
        'payload' => '{}',
        'signature' => 't=1234567890,te=invalid,li=',
        'secret' => 'whsk_test_sandbox',
    ])->assertSuccessful()
        ->assertJsonPath('success', false)
        ->assertJsonPath('exception_type', 'WebhookVerificationException');
});

it('returns WebhookVerificationException for empty payloads and UnexpectedResponseException when data has no id', function () {
    $secret = 'whsk_test_sandbox';

    $emptyPayload = '{}';
    $emptySignature = $this->postJson('/features/construct-event/generate-signature', [
        'payload' => $emptyPayload,
        'secret' => $secret,
    ])->assertSuccessful()->json('signature');

    $this->postJson('/features/construct-event/verify', [
        'payload' => $emptyPayload,
        'signature' => $emptySignature,
        'secret' => $secret,
    ])->assertSuccessful()
        ->assertJsonPath('success', false)
        ->assertJsonPath('exception_type', 'WebhookVerificationException');

    $noIdPayload = json_encode(['id' => 'evt_1', 'type' => 'payment_intent.succeeded', 'data' => ['resource' => 'payment_intent']], JSON_THROW_ON_ERROR);
    $noIdSignature = $this->postJson('/features/construct-event/generate-signature', [
        'payload' => $noIdPayload,
        'secret' => $secret,
    ])->assertSuccessful()->json('signature');

    $this->postJson('/features/construct-event/verify', [
        'payload' => $noIdPayload,
        'signature' => $noIdSignature,
        'secret' => $secret,
    ])->assertSuccessful()
        ->assertJsonPath('success', false)
        ->assertJsonPath('exception_type', 'UnexpectedResponseException');
});

it('validates required inputs on construct-event endpoints', function () {
    $this->postJson('/features/construct-event/verify', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['payload', 'signature', 'secret']);

    $this->postJson('/features/construct-event/generate-signature', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['payload', 'secret']);
});
