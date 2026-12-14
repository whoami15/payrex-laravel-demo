<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillingStatementRequest;
use App\Http\Requests\UpdateBillingStatementRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class BillingStatementController
{
    public function index(Request $request): Response
    {
        $after = $request->string('after')->toString() ?: null;
        $limit = min(max($request->integer('limit', 10), 1), 100);

        return Inertia::render('BillingStatements/Index', [
            'billingStatements' => Inertia::defer(function () use ($limit, $after): array {
                try {
                    return Payrex::billingStatements()->list(
                        limit: $limit,
                        after: $after,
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
                'limit' => $limit,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        return Inertia::render('BillingStatements/Create', [
            'customers' => User::query()->where('id', '!=', $currentUser->id)->get(['id', 'name', 'email', 'payrex_customer_id']),
            'products' => Product::query()->where('category', 'service')->inRandomOrder()->limit(5)->get(),
        ]);
    }

    public function store(StoreBillingStatementRequest $request): RedirectResponse
    {
        /** @var array{
         *     user_id: int|string,
         *     description?: string|null,
         *     line_items: list<array{product_id: int, quantity: int|string}>,
         * } $validated
         */
        $validated = $request->validated();

        /** @var User $user */
        $user = User::query()->findOrFail($validated['user_id']);

        $products = Product::query()->findMany(array_column($validated['line_items'], 'product_id'));

        try {
            $billingStatement = Payrex::billingStatements()->create(
                customerId: $user->ensurePayrexCustomerId(),
                description: $validated['description'] ?? null,
            );

            $failedItems = 0;
            foreach ($validated['line_items'] as $lineItem) {
                $product = $products->findOrFail($lineItem['product_id']);

                try {
                    Payrex::billingStatementLineItems()->create(
                        billingStatementId: $billingStatement,
                        description: $product->name,
                        unitPrice: $product->price,
                        quantity: (int) $lineItem['quantity'],
                    );
                } catch (PayrexException $exception) {
                    Log::warning('Failed to create billing statement line item', [
                        'billing_statement_id' => $billingStatement->id,
                        'error' => $exception->getMessage(),
                    ]);
                    $failedItems++;
                }
            }

            $message = 'Billing statement created as draft.';
            if ($failedItems > 0) {
                $message .= " However, {$failedItems} line item(s) failed to create.";

                Inertia::flash('message', $message)->flash('type', 'warning');

                return redirect()->route('billing-statements.show', $billingStatement->id);
            }

            Inertia::flash('message', $message);

            return redirect()->route('billing-statements.show', $billingStatement->id);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function show(string $id): Response|RedirectResponse
    {
        try {
            $billingStatement = Payrex::billingStatements()->retrieve($id);

            return Inertia::render('BillingStatements/Show', [
                'billingStatement' => $billingStatement->toArray(),
                'canBeFinalized' => $billingStatement->canBeFinalized(),
                'canBeVoided' => $billingStatement->canBeVoided(),
                'canBeMarkedUncollectible' => $billingStatement->canBeMarkedUncollectible(),
                'products' => $billingStatement->isDraft()
                    ? Product::query()->where('category', 'service')->inRandomOrder()->limit(5)->get()
                    : [],
            ]);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('billing-statements.index');
        }
    }

    public function update(UpdateBillingStatementRequest $request, string $id): RedirectResponse
    {
        /** @var array{description?: string|null} $validated */
        $validated = $request->validated();

        try {
            $billingStatement = Payrex::billingStatements()->retrieve($id);

            Payrex::billingStatements()->update(
                $id,
                description: $validated['description'] ?? null,
                dueAt: $request->date('due_at'),
                paymentSettings: $billingStatement->paymentSettings,
            );

            Inertia::flash('message', 'Billing statement updated.');

            return redirect()->route('billing-statements.show', $id);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function destroy(string $id): RedirectResponse
    {
        try {
            Payrex::billingStatements()->delete($id);

            Inertia::flash('message', 'Billing statement deleted.');

            return redirect()->route('billing-statements.index');
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function finalize(string $id): RedirectResponse
    {
        try {
            Payrex::billingStatements()->finalize($id);

            Inertia::flash('message', 'Billing statement finalized.');

            return redirect()->route('billing-statements.show', $id);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function send(string $id): RedirectResponse
    {
        try {
            Payrex::billingStatements()->send($id);

            Inertia::flash('message', 'Billing statement sent.');

            return redirect()->route('billing-statements.show', $id);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function void(string $id): RedirectResponse
    {
        try {
            Payrex::billingStatements()->void($id);

            Inertia::flash('message', 'Billing statement voided.');

            return redirect()->route('billing-statements.show', $id);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function markUncollectible(string $id): RedirectResponse
    {
        try {
            Payrex::billingStatements()->markUncollectible($id);

            Inertia::flash('message', 'Billing statement marked as uncollectible.');

            return redirect()->route('billing-statements.show', $id);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }
}
