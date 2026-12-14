<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class CustomerController
{
    public function index(Request $request): Response
    {
        $after = $request->string('after')->toString() ?: null;
        $name = $request->string('name')->toString() ?: null;
        $email = $request->string('email')->toString() ?: null;
        $limit = min(max($request->integer('limit', 10), 1), 100);

        return Inertia::render('Customers/Index', [
            'customers' => Inertia::defer(function () use ($limit, $after, $email, $name): array {
                try {
                    return Payrex::customers()->list(
                        limit: $limit,
                        after: $after,
                        email: $email,
                        name: $name,
                    )->toArray();
                } catch (PayrexException|MissingSecretKeyException $exception) {
                    return [
                        'data' => [],
                        'has_more' => false,
                        'error' => $exception->getMessage(),
                    ];
                }
            }),
            'filters' => [
                'name' => $name,
                'email' => $email,
                'limit' => $limit,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Customers/Create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        /** @var array<string, string|null> $validated */
        $validated = $request->validated();

        try {
            Payrex::customers()->create(
                name: (string) $validated['name'],
                email: (string) $validated['email'],
                billingDetails: $this->extractBillingDetails($validated),
            );

            Inertia::flash('message', 'Customer created.');

            return redirect()->route('customers.index');
        } catch (InvalidRequestException $exception) {
            if ($exception->errorsByParameter() !== []) {
                throw ValidationException::withMessages($exception->errorsByParameter());
            }

            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function show(string $id): Response|RedirectResponse
    {
        try {
            $customer = Payrex::customers()->retrieve($id);

            return Inertia::render('Customers/Show', [
                'customer' => $customer->toArray(),
            ]);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('customers.index');
        }
    }

    public function edit(string $id): Response|RedirectResponse
    {
        try {
            $customer = Payrex::customers()->retrieve($id);

            return Inertia::render('Customers/Edit', [
                'customer' => $customer->toArray(),
            ]);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('customers.index');
        }
    }

    public function update(UpdateCustomerRequest $request, string $id): RedirectResponse
    {
        /** @var array<string, string|null> $validated */
        $validated = $request->validated();

        try {
            Payrex::customers()->update(
                $id,
                name: (string) $validated['name'],
                email: (string) $validated['email'],
                billingDetails: $this->extractBillingDetails($validated),
            );

            Inertia::flash('message', 'Customer updated.');

            return redirect()->route('customers.show', $id);
        } catch (InvalidRequestException $exception) {
            if ($exception->errorsByParameter() !== []) {
                throw ValidationException::withMessages($exception->errorsByParameter());
            }

            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function destroy(string $id): RedirectResponse
    {
        try {
            Payrex::customers()->delete($id);

            Inertia::flash('message', 'Customer deleted.');

            return redirect()->route('customers.index');
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    /**
     * Build billing details only when real contact or address fields were supplied.
     *
     * Avoids sending an address containing only the default country when the address form is blank.
     *
     * @param  array<string, string|null>  $validated
     */
    protected function extractBillingDetails(array $validated): ?BillingDetails
    {
        $nonEmpty = static fn (?string $value): ?string => ($value !== null && $value !== '') ? $value : null;

        $address = Address::make(
            line1: $nonEmpty($validated['line1'] ?? null),
            line2: $nonEmpty($validated['line2'] ?? null),
            city: $nonEmpty($validated['city'] ?? null),
            state: $nonEmpty($validated['state'] ?? null),
            postalCode: $nonEmpty($validated['postal_code'] ?? null),
        );

        if ($address->toArray() !== []) {
            $address = Address::make(
                line1: $address->line1,
                line2: $address->line2,
                city: $address->city,
                state: $address->state,
                postalCode: $address->postalCode,
                country: $nonEmpty($validated['country'] ?? null),
            );
        }

        $billing = BillingDetails::make(
            phone: $nonEmpty($validated['phone'] ?? null),
            address: $address->toArray() !== [] ? $address : null,
        );

        return $billing->toArray() !== [] ? $billing : null;
    }
}
