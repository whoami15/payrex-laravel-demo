<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillingStatementLineItemRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class BillingStatementLineItemController
{
    public function store(StoreBillingStatementLineItemRequest $request, string $billingStatement): RedirectResponse
    {
        /** @var array{description: string, unit_price: float|int|numeric-string, quantity: int|string} $validated */
        $validated = $request->validated();

        try {
            Payrex::billingStatementLineItems()->create(
                billingStatementId: $billingStatement,
                description: $validated['description'],
                unitPrice: (int) round($validated['unit_price'] * 100),
                quantity: (int) $validated['quantity'],
            );

            Inertia::flash('message', 'Line item added.');

            return back();
        } catch (InvalidArgumentException|PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function update(StoreBillingStatementLineItemRequest $request, string $billingStatement, string $lineItem): RedirectResponse
    {
        /** @var array{description: string, unit_price: float|int|numeric-string, quantity: int|string} $validated */
        $validated = $request->validated();

        try {
            Payrex::billingStatementLineItems()->update(
                $lineItem,
                description: $validated['description'],
                unitPrice: (int) round($validated['unit_price'] * 100),
                quantity: (int) $validated['quantity'],
            );

            Inertia::flash('message', 'Line item updated.');

            return back();
        } catch (InvalidArgumentException|PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function destroy(string $billingStatement, string $lineItem): RedirectResponse
    {
        try {
            Payrex::billingStatementLineItems()->delete($lineItem);

            Inertia::flash('message', 'Line item deleted.');

            return back();
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }
}
