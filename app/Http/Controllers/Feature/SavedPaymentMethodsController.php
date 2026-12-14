<?php

declare(strict_types=1);

namespace App\Http\Controllers\Feature;

use App\Http\Requests\ChargeSavedPaymentMethodRequest;
use App\Http\Requests\CreateSetupIntentRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\ChargeUnconfirmedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class SavedPaymentMethodsController
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Features/SavedPaymentMethods', [
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'payrex_customer_id' => $user->payrexCustomerId(),
            ],
            'publicKey' => Payrex::publicKey(),
            'supportedPaymentMethods' => array_column(CreateSetupIntentRequest::SUPPORTED_PAYMENT_METHODS, 'value'),
            'paymentMethods' => Inertia::defer(function () use ($user): array {
                if (! $user->hasPayrexCustomerId()) {
                    return [
                        'data' => [],
                        'has_more' => false,
                    ];
                }

                try {
                    return $user->payrexPaymentMethods(limit: 20)->toArray();
                } catch (PayrexException|MissingSecretKeyException $exception) {
                    return [
                        'data' => [],
                        'has_more' => false,
                        'error' => $exception->getMessage(),
                    ];
                }
            }),
        ]);
    }

    public function createSetupIntent(CreateSetupIntentRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var list<string> $paymentMethods */
        $paymentMethods = $request->validated('payment_methods');

        try {
            $setupIntent = $user->createPayrexSetupIntent(
                paymentMethods: $paymentMethods,
                usage: SetupIntentUsage::OffSession,
            );

            return response()->json([
                'client_secret' => $setupIntent->clientSecret,
                'return_url' => route('features.saved-payment-methods'),
            ]);
        } catch (PayrexException|MissingSecretKeyException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        }
    }

    public function destroy(Request $request, string $paymentMethod): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $user->deletePayrexPaymentMethod($paymentMethod);

            Inertia::flash('message', 'Payment method removed.');
        } catch (CustomerNotCreatedException|PayrexException|MissingSecretKeyException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');
        }

        return back();
    }

    public function charge(ChargeSavedPaymentMethodRequest $request, string $paymentMethod): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{amount: float|int|numeric-string, description?: string|null} $validated */
        $validated = $request->validated();

        try {
            // The ID comes from the URL, so look it up among the user's own methods
            $savedPaymentMethod = $user->payrexPaymentMethods(limit: 100)
                ->collect()
                ->firstWhere('id', $paymentMethod);

            if ($savedPaymentMethod === null) {
                Inertia::flash('message', 'You have not saved this payment method.')->flash('type', 'error');

                return back();
            }

            $paymentIntent = $user->chargeWithPayrex(
                (int) round($validated['amount'] * 100),
                $savedPaymentMethod,
                description: $validated['description'] ?? null,
            );

            Inertia::flash('message', 'Charge started. PayRex sends payment_intent.succeeded when it completes.');

            return redirect()->route('payment-intents.show', $paymentIntent->id);
        } catch (ChargeUnconfirmedException $exception) {
            Inertia::flash('message', 'PayRex did not confirm the charge. Check the status here before you charge again.')->flash('type', 'error');

            return redirect()->route('payment-intents.show', $exception->paymentIntent->id);
        } catch (InvalidArgumentException|PayrexException|MissingSecretKeyException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }
}
