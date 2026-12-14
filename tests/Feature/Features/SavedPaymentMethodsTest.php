<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use LegionHQ\LaravelPayrex\Facades\Payrex;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
});

function customerUser(?string $customerId = 'cus_123'): User
{
    $user = User::factory()->create();
    $user->forceFill(['payrex_customer_id' => $customerId])->save();

    return $user;
}

it('lists the saved payment methods of the signed-in customer', function () {
    Payrex::fake();

    $this->actingAs(customerUser())
        ->get('/features/saved-payment-methods')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Features/SavedPaymentMethods')
            ->where('user.payrex_customer_id', 'cus_123')
            ->has('publicKey')
            ->missing('paymentMethods')
            ->loadDeferredProps(fn (Assert $reload) => $reload->has('paymentMethods.data', 1)));

    Payrex::assertSent('GET customers/cus_123/payment_methods');
});

it('creates a PayRex customer and an off-session setup intent', function () {
    Payrex::fake();
    $user = customerUser(null);

    $this->actingAs($user)
        ->postJson('/features/saved-payment-methods/setup-intent', ['payment_methods' => ['gcash', 'maya']])
        ->assertSuccessful()
        ->assertJsonPath('client_secret', 'si_fake_2_secret_xxxxx')
        ->assertJsonPath('return_url', route('features.saved-payment-methods'));

    expect($user->fresh()->payrex_customer_id)->toBe('cus_fake_1');

    Payrex::assertSent('POST setup_intents', [
        'customer_id' => 'cus_fake_1',
        'payment_methods' => ['gcash', 'maya'],
        'usage' => 'off_session',
    ]);
});

it('only offers payment methods that setup intents support', function () {
    Payrex::fake();

    $this->actingAs(customerUser())
        ->postJson('/features/saved-payment-methods/setup-intent', ['payment_methods' => ['card']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment_methods.0');

    Payrex::assertNothingSent();
});

it('deletes a saved payment method', function () {
    Payrex::fake();

    $this->actingAs(customerUser())
        ->delete('/features/saved-payment-methods/pm_1')
        ->assertRedirect();

    Payrex::assertSent('DELETE customers/cus_123/payment_methods/pm_1');
});

it('charges a saved payment method without the customer present', function () {
    $fake = Payrex::fake([
        'GET customers/cus_123/payment_methods' => ['data' => [['id' => 'pm_1', 'type' => 'gcash']]],
        'POST payment_intents/*/attach' => ['status' => 'processing', 'payment_method_id' => 'pm_1'],
    ]);
    $this->actingAs(customerUser());

    $this->post('/features/saved-payment-methods/pm_of_another_customer/charge', ['amount' => 150])->assertRedirect();
    Payrex::assertNotSent('POST payment_intents');

    $this->post('/features/saved-payment-methods/pm_1/charge', ['amount' => 150])
        ->assertRedirect(route('payment-intents.show', 'pi_fake_3'));

    [, , $create, $attach] = $fake->recorded();

    expect($create->is('POST', 'payment_intents'))->toBeTrue()
        ->and($create['amount'])->toBe(15000)
        ->and($create['customer_id'])->toBe('cus_123')
        ->and($create['payment_methods'])->toBe(['gcash'])
        ->and($attach->is('POST', 'payment_intents/pi_fake_3/attach'))->toBeTrue()
        ->and($attach['payment_method_id'])->toBe('pm_1');
});

it('requires an amount to charge', function () {
    Payrex::fake();

    $this->actingAs(customerUser())
        ->post('/features/saved-payment-methods/pm_1/charge')
        ->assertSessionHasErrors('amount');

    Payrex::assertNothingSent();
});
