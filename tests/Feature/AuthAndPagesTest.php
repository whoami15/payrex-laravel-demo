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

it('redirects guests to login for protected routes', function (string $uri) {
    $this->get($uri)->assertRedirect('/login');
})->with([
    '/dashboard',
    '/customers',
    '/payment-intents',
    '/elements',
    '/checkout-sessions',
    '/billing-statements',
    '/webhooks',
    '/features/billable-customer',
    '/features/saved-payment-methods',
    '/features/pagination',
    '/features/error-handling',
    '/features/webhook-events',
    '/features/default-currency',
    '/features/construct-event',
    '/features/artisan-commands',
]);

it('renders authenticated Inertia pages', function (string $uri, string $component) {
    Payrex::fake();

    $this->actingAs(User::factory()->create())
        ->get($uri)
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    ['/dashboard', 'Dashboard'],
    ['/customers', 'Customers/Index'],
    ['/customers/create', 'Customers/Create'],
    ['/payment-intents', 'PaymentIntents/Index'],
    ['/payment-intents/create', 'PaymentIntents/Create'],
    ['/elements', 'Elements/Index'],
    ['/checkout-sessions', 'CheckoutSessions/Index'],
    ['/checkout-sessions/create', 'CheckoutSessions/Create'],
    ['/billing-statements', 'BillingStatements/Index'],
    ['/billing-statements/create', 'BillingStatements/Create'],
    ['/webhooks', 'Webhooks/Index'],
    ['/webhooks/create', 'Webhooks/Create'],
    ['/webhooks/received', 'Webhooks/ReceivedEvents'],
    ['/features/billable-customer', 'Features/BillableCustomer'],
    ['/features/saved-payment-methods', 'Features/SavedPaymentMethods'],
    ['/features/pagination', 'Features/Pagination'],
    ['/features/error-handling', 'Features/ErrorHandling'],
    ['/features/webhook-events', 'Features/WebhookEvents'],
    ['/features/default-currency', 'Features/DefaultCurrency'],
    ['/features/construct-event', 'Features/ConstructEvent'],
    ['/features/artisan-commands', 'Features/ArtisanCommands'],
]);
