<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CreateElementsPaymentIntentRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class ElementsController
{
    public function index(Request $request): Response
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        return Inertia::render('Elements/Index', [
            'products' => Product::query()->where('category', 'product')->inRandomOrder()->get(),
            'customers' => User::query()->where('id', '!=', $currentUser->id)->get(['id', 'name', 'email', 'phone', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country', 'payrex_customer_id']),
            'publicKey' => Payrex::publicKey(),
        ]);
    }

    public function createIntent(CreateElementsPaymentIntentRequest $request): JsonResponse
    {
        /** @var array{
         *     amount: float|int|numeric-string,
         *     description: string,
         *     payment_methods: list<string>,
         *     user_id?: int|string|null,
         *     capture_type?: string|null,
         *     statement_descriptor?: string|null,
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

            $paymentIntent = $builder->create();

            return response()->json([
                'client_secret' => $paymentIntent->clientSecret,
                'return_url' => route('elements.success'),
            ]);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        } catch (PayrexApiException $exception) {
            $status = $exception->statusCode === 400 ? 422 : $exception->statusCode;

            return response()->json([
                'error' => $exception->getMessage(),
                'errors' => $exception->errorsByParameter(),
            ], $status);
        } catch (ApiConnectionException $exception) {
            return response()->json(['error' => $exception->getMessage()], 503);
        } catch (PayrexException|MissingSecretKeyException $exception) {
            return response()->json(['error' => $exception->getMessage()], 500);
        }
    }
}
