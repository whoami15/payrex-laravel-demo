<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->actingAs(User::factory()->create());
});

it('redirects immediately to hosted checkout via Inertia 409 when redirect_now is true', function () {
    Payrex::fake([
        'POST checkout_sessions' => ['url' => 'https://checkout.payrexhq.com/c/cs_live_redirect'],
    ]);

    $product = Product::query()->create(['name' => 'Coffee', 'price' => 15000]);

    $this->withHeaders(['X-Inertia' => 'true'])
        ->post('/checkout-sessions', [
            'line_items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_methods' => ['gcash'],
            'redirect_now' => true,
        ])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://checkout.payrexhq.com/c/cs_live_redirect');
});

it('omits country from billing details when address fields are blank', function () {
    Payrex::fake();

    $this->post('/customers', [
        'name' => 'Maria',
        'email' => 'maria@example.com',
        'country' => 'PH',
    ])->assertRedirect(route('customers.index'));

    Payrex::assertSentExactly('POST customers', [
        'name' => 'Maria',
        'email' => 'maria@example.com',
        'currency' => 'PHP',
    ]);
});

it('maps PayRex InvalidRequestException parameter errors to Laravel validation errors on customer store', function () {
    Payrex::fake([
        'POST customers' => PayrexFake::error(400, 'parameter_invalid', 'Invalid email address.', 'email'),
    ]);

    $this->post('/customers', [
        'name' => 'Maria',
        'email' => 'maria@example.com',
    ])->assertSessionHasErrors(['email' => 'Invalid email address.']);
});

it('handles payment success callback for valid, invalid, and missing client secrets', function () {
    Payrex::fake([
        'GET payment_intents/pi_123' => [
            'id' => 'pi_123',
            'client_secret' => 'pi_123_secret_abc',
            'status' => 'awaiting_capture',
        ],
    ]);

    $this->get('/elements/success?payment_intent_client_secret=pi_123_secret_abc')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Elements/Success')
            ->where('status', 'awaiting_capture')
            ->where('paymentIntent.id', 'pi_123'));

    $this->get('/elements/success?payment_intent_client_secret=not_a_valid_secret')
        ->assertRedirect(route('elements.index'));

    $this->get('/elements/success')
        ->assertRedirect(route('elements.index'));
});

it('supports full billing statement draft lifecycle and line item CRUD', function () {
    Payrex::fake();

    $this->post('/billing-statements/bstm_1/line-items', [
        'description' => 'Consulting',
        'unit_price' => 500,
        'quantity' => 2,
    ])->assertRedirect();

    $this->put('/billing-statements/bstm_1/line-items/bstm_li_1', [
        'description' => 'Consulting Updated',
        'unit_price' => 600,
        'quantity' => 1,
    ])->assertRedirect();

    $this->delete('/billing-statements/bstm_1/line-items/bstm_li_1')->assertRedirect();
    $this->delete('/billing-statements/bstm_1')->assertRedirect(route('billing-statements.index'));
    $this->post('/billing-statements/bstm_2/finalize')->assertRedirect(route('billing-statements.show', 'bstm_2'));
    $this->post('/billing-statements/bstm_2/send')->assertRedirect(route('billing-statements.show', 'bstm_2'));
    $this->post('/billing-statements/bstm_2/void')->assertRedirect(route('billing-statements.show', 'bstm_2'));
    $this->post('/billing-statements/bstm_2/mark-uncollectible')->assertRedirect(route('billing-statements.show', 'bstm_2'));

    Payrex::assertSent('POST billing_statement_line_items', ['billing_statement_id' => 'bstm_1', 'unit_price' => 50000]);
    Payrex::assertSent('PUT billing_statement_line_items/bstm_li_1', ['unit_price' => 60000]);
    Payrex::assertSent('DELETE billing_statement_line_items/bstm_li_1');
    Payrex::assertSent('DELETE billing_statements/bstm_1');
    Payrex::assertSent('POST billing_statements/bstm_2/finalize');
    Payrex::assertSent('POST billing_statements/bstm_2/send');
    Payrex::assertSent('POST billing_statements/bstm_2/void');
    Payrex::assertSent('POST billing_statements/bstm_2/mark_uncollectible');
});

it('supports full-amount payment intent capture when amount is omitted', function () {
    Payrex::fake([
        'GET payment_intents/pi_99' => [
            'id' => 'pi_99',
            'status' => 'awaiting_capture',
            'amount' => 25000,
            'amount_capturable' => 25000,
        ],
    ]);

    $this->post('/payment-intents/pi_99/capture', [])->assertRedirect(route('payment-intents.show', 'pi_99'));

    Payrex::assertSentExactly('POST payment_intents/pi_99/capture', ['amount' => 25000]);
});

it('handles charging or deleting a saved payment method when user has no PayRex customer without 500', function () {
    Payrex::fake();

    $this->delete('/features/saved-payment-methods/pm_1')->assertRedirect();
    $this->post('/features/saved-payment-methods/pm_1/charge', ['amount' => 100])->assertRedirect();

    Payrex::assertNothingSent();
});

it('exposes accurate domain guards on payment, payment intent, and billing statement detail pages', function () {
    Payrex::fake([
        'GET payments/pay_qrph' => [
            'id' => 'pay_qrph',
            'status' => 'paid',
            'amount' => 10000,
            'amount_refunded' => 0,
            'refunded' => false,
            'payment_method' => [
                'type' => 'qrph',
                'qrph' => [
                    'account_name' => 'Juan Dela Cruz',
                    'last4_account_number' => '4321',
                    'account_institution' => 'GXCHPHM2XXX',
                    'account_institution_name' => 'GCash',
                ],
            ],
        ],
        'GET payments/pay_card' => [
            'id' => 'pay_card',
            'status' => 'paid',
            'amount' => 10000,
            'amount_refunded' => 3000,
            'refunded' => true,
            'payment_method' => ['type' => 'card'],
        ],
        'GET payments/pay_refunded' => [
            'id' => 'pay_refunded',
            'status' => 'paid',
            'amount' => 10000,
            'amount_refunded' => 10000,
            'refunded' => true,
            'payment_method' => ['type' => 'card'],
        ],
        'GET payment_intents/pi_hold' => [
            'id' => 'pi_hold',
            'status' => 'awaiting_capture',
            'amount' => 10000,
            'amount_capturable' => 10000,
        ],
        'GET billing_statements/bstm_void' => [
            'id' => 'bstm_void',
            'status' => 'void',
        ],
    ]);

    $this->get('/payments/pay_qrph')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Payments/Show')
            ->where('isRefundable', false)
            ->where('qrph.account_institution_name', 'GCash'));

    $this->get('/payments/pay_refunded')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Payments/Show')
            ->where('isRefundable', false)
            ->where('isFullyRefunded', true));

    $this->get('/payments/pay_card')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Payments/Show')
            ->where('isRefundable', true)
            ->where('isPartiallyRefunded', true)
            ->where('isFullyRefunded', false)
            ->where('refundableAmount', 7000));

    $this->get('/payment-intents/pi_hold')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('PaymentIntents/Show')
            ->where('canBeCaptured', true)
            ->where('canBeCanceled', true));

    $this->get('/billing-statements/bstm_void')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('BillingStatements/Show')
            ->where('canBeFinalized', false)
            ->where('canBeVoided', false)
            ->where('canBeMarkedUncollectible', true));
});
