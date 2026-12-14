<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Facades\Payrex;

beforeEach(function () {
    Http::preventStrayRequests();
    Payrex::fake();

    $this->actingAs(User::factory()->create());
});

it('creates a manual-capture payment intent for a customer', function () {
    $customer = User::factory()->create();
    $customer->forceFill(['payrex_customer_id' => 'cus_42'])->save();

    $this->post('/payment-intents', [
        'amount' => 250,
        'description' => 'Order 7',
        'payment_methods' => ['card'],
        'capture_type' => 'manual',
        'user_id' => $customer->id,
        'statement_descriptor' => 'DEMO SHOP',
    ])->assertRedirect(route('payment-intents.show', 'pi_fake_1'));

    Payrex::assertSentExactly('POST payment_intents', [
        'amount' => 25000,
        'payment_methods' => ['card'],
        'description' => 'Order 7',
        'statement_descriptor' => 'DEMO SHOP',
        'customer_id' => 'cus_42',
        'payment_method_options' => ['card' => ['capture_type' => 'manual']],
        'currency' => 'PHP',
    ]);
});

it('captures part of a payment intent', function () {
    $this->post('/payment-intents/pi_1/capture', ['amount' => 50])->assertRedirect();

    Payrex::assertSentExactly('POST payment_intents/pi_1/capture', ['amount' => 5000]);
});

it('creates a checkout session', function () {
    $product = Product::query()->create(['name' => 'Mug', 'price' => 30000]);

    $this->post('/checkout-sessions', [
        'line_items' => [['product_id' => $product->id, 'quantity' => 2]],
        'payment_methods' => ['gcash'],
    ])->assertRedirect(route('checkout-sessions.show', 'cs_fake_1'));

    Payrex::assertSentExactly('POST checkout_sessions', [
        'line_items' => [
            ['name' => 'Mug', 'amount' => 30000, 'quantity' => 2],
        ],
        'success_url' => route('checkout-sessions.index'),
        'cancel_url' => route('checkout-sessions.index'),
        'payment_methods' => ['gcash'],
        'currency' => 'PHP',
    ]);
});

it('creates and updates a customer with billing details', function () {
    $this->post('/customers', ['name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '0917', 'city' => 'Makati'])
        ->assertRedirect(route('customers.index'));
    $this->put('/customers/cus_1', ['name' => 'Ana Cruz', 'email' => 'ana@example.com'])->assertRedirect();

    Payrex::assertSentExactly('POST customers', [
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'billing_details' => ['phone' => '0917', 'address' => ['city' => 'Makati']],
        'currency' => 'PHP',
    ]);
    Payrex::assertSentExactly('PUT customers/cus_1', ['name' => 'Ana Cruz', 'email' => 'ana@example.com']);
});

it('creates a refund', function () {
    $this->post('/refunds', ['payment_id' => 'pay_1', 'amount' => 100, 'reason' => 'others', 'remarks' => 'Damaged'])
        ->assertRedirect(route('payments.show', 'pay_1'));

    Payrex::assertSentExactly('POST refunds', [
        'payment_id' => 'pay_1',
        'amount' => 10000,
        'reason' => 'others',
        'remarks' => 'Damaged',
        'currency' => 'PHP',
    ]);
});

it('creates a billing statement with its line items and updates it', function () {
    $customer = User::factory()->create();
    $customer->forceFill(['payrex_customer_id' => 'cus_42'])->save();
    $product = Product::query()->create(['name' => 'Plan', 'price' => 99900]);

    $this->post('/billing-statements', [
        'user_id' => $customer->id,
        'line_items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertRedirect(route('billing-statements.show', 'bstm_fake_1'));

    $this->put('/billing-statements/bstm_1', ['due_at' => '2027-01-31', 'description' => 'January'])->assertRedirect();

    Payrex::assertSentExactly('POST billing_statements', ['customer_id' => 'cus_42', 'currency' => 'PHP']);
    Payrex::assertSentExactly('POST billing_statement_line_items', [
        'billing_statement_id' => 'bstm_fake_1',
        'description' => 'Plan',
        'unit_price' => 99900,
        'quantity' => 1,
    ]);

    Payrex::assertSent('PUT billing_statements/bstm_1', [
        'description' => 'January',
        'due_at' => CarbonImmutable::parse('2027-01-31'),
        'payment_settings' => ['payment_methods' => ['bdo_installment', 'card', 'gcash', 'maya', 'qrph']],
    ]);
});

it('creates a webhook endpoint', function () {
    $this->post('/webhooks', ['url' => 'https://shop.test/payrex/webhook', 'events' => ['payment_intent.succeeded']])
        ->assertRedirect();

    Payrex::assertSentExactly('POST webhooks', [
        'url' => 'https://shop.test/payrex/webhook',
        'events' => ['payment_intent.succeeded'],
    ]);
});

it('creates a payment intent for PayRex Elements', function () {
    $this->postJson('/elements/create-intent', [
        'amount' => 99.5,
        'description' => 'Sticker',
        'payment_methods' => ['card', 'gcash'],
    ])->assertSuccessful()
        ->assertJsonPath('client_secret', 'pi_fake_1_secret_xxxxx')
        ->assertJsonPath('return_url', route('elements.success'));

    Payrex::assertSentExactly('POST payment_intents', [
        'amount' => 9950,
        'payment_methods' => ['card', 'gcash'],
        'description' => 'Sticker',
        'currency' => 'PHP',
    ]);
});
