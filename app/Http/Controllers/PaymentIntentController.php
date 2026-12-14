<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CapturePaymentIntentRequest;
use App\Http\Requests\StorePaymentIntentRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class PaymentIntentController
{
    public function index(): Response
    {
        return Inertia::render('PaymentIntents/Index');
    }

    public function create(Request $request): Response
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        return Inertia::render('PaymentIntents/Create', [
            'products' => Product::query()->where('category', 'product')->inRandomOrder()->get(),
            'customers' => User::query()->where('id', '!=', $currentUser->id)->get(['id', 'name', 'email', 'payrex_customer_id']),
        ]);
    }

    public function store(StorePaymentIntentRequest $request): RedirectResponse
    {
        /** @var array{
         *     amount: float|int|numeric-string,
         *     description: string,
         *     payment_methods: list<string>,
         *     capture_type?: string|null,
         *     user_id?: int|string|null,
         *     statement_descriptor?: string|null,
         *     metadata?: array<string, string|null>|null,
         * } $validated
         */
        $validated = $request->validated();

        try {
            $builder = Payrex::paymentIntent((int) round($validated['amount'] * 100))
                ->paymentMethods($validated['payment_methods'])
                ->description($validated['description']);

            $userId = $validated['user_id'] ?? null;
            if ($userId !== null && $userId !== '') {
                /** @var User $user */
                $user = User::query()->findOrFail($userId);
                $builder->forCustomer($user);
            }

            if (($validated['statement_descriptor'] ?? null) !== null && $validated['statement_descriptor'] !== '') {
                $builder->statementDescriptor($validated['statement_descriptor']);
            }

            if (($validated['capture_type'] ?? null) === CaptureType::Manual->value) {
                $builder->manualCapture();
            }

            $metadata = array_filter($validated['metadata'] ?? [], fn (?string $value): bool => $value !== null && $value !== '');

            if ($metadata !== []) {
                $builder->metadata($metadata);
            }

            $paymentIntent = $builder->create();

            Inertia::flash('message', 'Payment intent created.');

            return redirect()->route('payment-intents.show', $paymentIntent->id);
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
            $paymentIntent = Payrex::paymentIntents()->retrieve($id);

            return Inertia::render('PaymentIntents/Show', [
                'paymentIntent' => $paymentIntent->toArray(),
                'canBeCaptured' => $paymentIntent->canBeCaptured(),
                'canBeCanceled' => $paymentIntent->canBeCanceled(),
            ]);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('payment-intents.index');
        }
    }

    public function cancel(string $id): RedirectResponse
    {
        try {
            Payrex::paymentIntents()->cancel($id);

            Inertia::flash('message', 'Payment intent canceled.');

            return redirect()->route('payment-intents.show', $id);
        } catch (InvalidArgumentException|PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function capture(CapturePaymentIntentRequest $request, string $id): RedirectResponse
    {
        /** @var array{amount?: float|int|numeric-string|null} $validated */
        $validated = $request->validated();

        try {
            $amount = isset($validated['amount'])
                ? (int) round($validated['amount'] * 100)
                : Payrex::paymentIntents()->retrieve($id)->amountCapturable ?? 0;

            Payrex::paymentIntents()->capture($id, $amount);

            Inertia::flash('message', 'Payment intent captured.');

            return redirect()->route('payment-intents.show', $id);
        } catch (InvalidArgumentException|PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }
}
