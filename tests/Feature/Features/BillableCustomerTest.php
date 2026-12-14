<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Facades\Payrex;

beforeEach(function () {
    Http::preventStrayRequests();
    Payrex::fake();
});

it('creates, retrieves, syncs, and deletes a billable PayRex customer', function () {
    $user = User::factory()->create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'phone' => '+639171234567',
        'city' => 'Makati',
        'country' => 'PH',
    ]);

    $this->actingAs($user)
        ->postJson('/features/billable-customer/create')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('payrex_customer_id', 'cus_fake_1');

    expect($user->fresh()->payrexCustomerId())->toBe('cus_fake_1');

    Payrex::assertSent('POST customers', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'billing_details.phone' => '+639171234567',
        'billing_details.address.city' => 'Makati',
    ]);

    $this->actingAs($user->fresh())
        ->postJson('/features/billable-customer/retrieve')
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    $this->actingAs($user->fresh())
        ->postJson('/features/billable-customer/sync')
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    Payrex::assertSent('PUT customers/cus_fake_1', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'billing_details.phone' => '+639171234567',
    ]);

    $this->actingAs($user->fresh())
        ->postJson('/features/billable-customer/delete')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('payrex_customer_id', null);

    expect($user->fresh()->payrexCustomerId())->toBeNull();
});

it('returns 422 instead of 500 when creating an already-linked customer', function () {
    $user = User::factory()->create();
    $user->forceFill(['payrex_customer_id' => 'cus_existing'])->save();

    $this->actingAs($user)
        ->postJson('/features/billable-customer/create')
        ->assertUnprocessable()
        ->assertJsonPath('success', false);

    Payrex::assertNothingSent();
});

it('returns 422 instead of 500 when retrieving, syncing, or deleting an unlinked customer', function (string $action) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson("/features/billable-customer/{$action}")
        ->assertUnprocessable()
        ->assertJsonPath('success', false);

    Payrex::assertNothingSent();
})->with(['retrieve', 'sync', 'delete']);
