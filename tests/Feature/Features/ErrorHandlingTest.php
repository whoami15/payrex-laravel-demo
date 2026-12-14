<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->actingAs(User::factory()->create());
});

it('reports a missing resource with its error code', function () {
    Payrex::fake(['GET customers/*' => PayrexFake::error(404, 'resource_not_found', 'Customer with id cus_nonexistent_id does not exist.')]);

    $this->postJson('/features/error-handling/trigger', ['type' => 'not_found'])
        ->assertSuccessful()
        ->assertJsonPath('error.type', 'ResourceNotFoundException')
        ->assertJsonPath('error.status_code', 404)
        ->assertJsonPath('error.is_retryable', false)
        ->assertJsonPath('error.error_code', 'resource_not_found')
        ->assertJsonPath('error.request_id', null);
});

it('preserves unknown future PayRex error codes and flags retryable errors', function () {
    Payrex::fake(['GET customers/*' => PayrexFake::error(429, 'custom_future_throttle', 'Too many requests.')]);

    $this->postJson('/features/error-handling/trigger', ['type' => 'not_found'])
        ->assertSuccessful()
        ->assertJsonPath('error.type', 'RateLimitException')
        ->assertJsonPath('error.status_code', 429)
        ->assertJsonPath('error.is_retryable', true)
        ->assertJsonPath('error.error_code', 'custom_future_throttle');
});

it('groups validation errors by parameter', function () {
    Payrex::fake(['POST payment_intents' => PayrexFake::error(400, 'parameter_below_minimum', 'Provide a value greater than or equal 2000 for amount.', 'amount')]);

    $this->postJson('/features/error-handling/trigger', ['type' => 'invalid_request'])
        ->assertSuccessful()
        ->assertJsonPath('error.type', 'InvalidRequestException')
        ->assertJsonPath('error.error_code', 'parameter_below_minimum')
        ->assertJsonPath('error.errors.0.parameter', 'amount')
        ->assertJsonPath('error.errors_by_parameter.amount.0', 'Provide a value greater than or equal 2000 for amount.');
});

it('reports an endpoint that does not exist through a raw request', function () {
    Payrex::fake(['GET payouts' => PayrexFake::error(404, 'route_not_found', 'Request URL (GET: /payouts) does not exist.')]);

    $this->postJson('/features/error-handling/trigger', ['type' => 'route_not_found'])
        ->assertSuccessful()
        ->assertJsonPath('error.type', 'ResourceNotFoundException')
        ->assertJsonPath('error.error_code', 'route_not_found');

    Payrex::assertSent(fn ($request) => $request->is('GET', 'payouts'));
});

it('reports a connection failure as a PayRex exception', function () {
    Http::fake(['*' => Http::failedConnection()]);

    $this->postJson('/features/error-handling/trigger', ['type' => 'connection'])
        ->assertSuccessful()
        ->assertJsonPath('error.type', 'ApiConnectionException')
        ->assertJsonPath('error.status_code', null);
});
