<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreCheckoutSessionRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;

class CheckoutSessionController
{
    public function index(): Response
    {
        return Inertia::render('CheckoutSessions/Index');
    }

    public function create(Request $request): Response
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        return Inertia::render('CheckoutSessions/Create', [
            'products' => Product::query()->where('category', 'product')->inRandomOrder()->get(),
            'customers' => User::query()->where('id', '!=', $currentUser->id)->get(['id', 'name', 'email', 'payrex_customer_id']),
        ]);
    }

    public function store(StoreCheckoutSessionRequest $request): RedirectResponse|PayrexRedirect
    {
        /** @var array{
         *     line_items: list<array{product_id: int, quantity: int|string}>,
         *     payment_methods: list<string>,
         *     description?: string|null,
         *     user_id?: int|string|null,
         *     redirect_now?: bool|null,
         * } $validated
         */
        $validated = $request->validated();

        $products = Product::query()->findMany(array_column($validated['line_items'], 'product_id'));

        try {
            $builder = Payrex::checkout()
                ->successUrl(route('checkout-sessions.index'))
                ->cancelUrl(route('checkout-sessions.index'))
                ->paymentMethods($validated['payment_methods']);

            foreach ($validated['line_items'] as $item) {
                $product = $products->findOrFail($item['product_id']);

                $builder->item(
                    name: $product->name,
                    amount: $product->price,
                    quantity: (int) $item['quantity'],
                    description: $product->description,
                    image: $product->image,
                );
            }

            $userId = $validated['user_id'] ?? null;
            if ($userId !== null && $userId !== '') {
                /** @var User $user */
                $user = User::query()->findOrFail($userId);
                $builder->forCustomer($user);
            }

            if (($validated['description'] ?? null) !== null && $validated['description'] !== '') {
                $builder->description($validated['description']);
            }

            $checkoutSession = $builder->create();

            if ($request->boolean('redirect_now')) {
                return $checkoutSession->redirect();
            }

            Inertia::flash('message', 'Checkout session created.');

            return redirect()->route('checkout-sessions.show', $checkoutSession->id);
        } catch (InvalidRequestException $exception) {
            if ($exception->errorsByParameter() !== []) {
                throw ValidationException::withMessages($exception->errorsByParameter());
            }

            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        } catch (InvalidArgumentException|PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function show(string $id): Response|RedirectResponse
    {
        try {
            $checkoutSession = Payrex::checkoutSessions()->retrieve($id);

            return Inertia::render('CheckoutSessions/Show', [
                'checkoutSession' => $checkoutSession->toArray(),
            ]);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('checkout-sessions.index');
        }
    }

    public function expire(string $id): RedirectResponse
    {
        try {
            Payrex::checkoutSessions()->expire($id);

            Inertia::flash('message', 'Checkout session expired.');

            return redirect()->route('checkout-sessions.show', $id);
        } catch (InvalidArgumentException|PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }
}
