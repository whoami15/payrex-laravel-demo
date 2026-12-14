<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->actingAs(User::factory()->create());
});

it('redacts secret_key from webhook list and show props', function () {
    Payrex::fake([
        'GET webhooks' => [
            'resource' => 'list',
            'has_more' => false,
            'data' => [
                [
                    'id' => 'wh_123',
                    'resource' => 'webhook',
                    'url' => 'https://shop.test/payrex/webhook',
                    'secret_key' => 'whsk_super_secret',
                    'status' => 'enabled',
                    'events' => ['payment_intent.succeeded'],
                    'livemode' => false,
                    'created_at' => 1700000000,
                    'updated_at' => 1700000000,
                ],
            ],
        ],
        'GET webhooks/wh_123' => [
            'id' => 'wh_123',
            'secret_key' => 'whsk_super_secret',
            'status' => 'enabled',
        ],
    ]);

    $this->get('/webhooks')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Webhooks/Index')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('webhooks.data', 1)
                ->missing('webhooks.data.0.secret_key')));

    $this->get('/webhooks/wh_123')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Webhooks/Show')
            ->where('webhook.id', 'wh_123')
            ->missing('webhook.secret_key'));
});

it('passes all package WebhookEventType values to webhooks create', function () {
    $this->get('/webhooks/create')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Webhooks/Create')
            ->has('availableEvents', count(WebhookEventType::cases())));
});

it('toggles an enabled webhook endpoint to disabled', function () {
    Payrex::fake(['GET webhooks/wh_1' => ['status' => 'enabled']]);

    $this->post('/webhooks/wh_1/toggle')->assertRedirect();

    Payrex::assertSent('POST webhooks/wh_1/disable');
});

it('blocks webhook deletion when DEMO_ALLOW_WEBHOOK_DELETE is false', function () {
    Payrex::fake();
    config()->set('demo.allow_webhook_delete', false);

    $this->delete('/webhooks/wh_1')->assertRedirect();

    Payrex::assertNothingSent();
});

it('deletes a webhook endpoint when DEMO_ALLOW_WEBHOOK_DELETE is true', function () {
    Payrex::fake();
    config()->set('demo.allow_webhook_delete', true);

    $this->delete('/webhooks/wh_1')->assertRedirect(route('webhooks.index'));

    Payrex::assertSent('DELETE webhooks/wh_1');
});

it('rejects incoming webhooks with an invalid signature', function () {
    $this->postJson('/payrex/webhook', ['id' => 'evt_1', 'type' => 'payment_intent.succeeded'], [
        'Payrex-Signature' => 't=1234567890,te=bad_signature,li=',
    ])->assertForbidden();
});
