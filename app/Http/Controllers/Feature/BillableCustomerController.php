<?php

declare(strict_types=1);

namespace App\Http\Controllers\Feature;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

class BillableCustomerController
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Features/BillableCustomer', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'payrex_customer_id' => $user->payrexCustomerId(),
            ],
        ]);
    }

    public function createCustomer(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $customer = $user->createAsPayrexCustomer();
            $user->refresh();

            return response()->json([
                'success' => true,
                'customer' => $customer->toArray(),
                'payrex_customer_id' => $user->payrexCustomerId(),
            ]);
        } catch (CustomerAlreadyCreatedException|PayrexException|MissingSecretKeyException $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    public function retrieveCustomer(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $customer = $user->asPayrexCustomer();

            return response()->json([
                'success' => true,
                'customer' => $customer->toArray(),
            ]);
        } catch (CustomerNotCreatedException|PayrexException|MissingSecretKeyException $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    public function syncCustomer(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $customer = $user->syncPayrexCustomerDetails();

            return response()->json([
                'success' => true,
                'customer' => $customer->toArray(),
            ]);
        } catch (CustomerNotCreatedException|PayrexException|MissingSecretKeyException $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    public function deleteCustomer(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $result = $user->deleteAsPayrexCustomer();
            $user->refresh();

            return response()->json([
                'success' => true,
                'result' => $result->toArray(),
                'payrex_customer_id' => $user->payrexCustomerId(),
            ]);
        } catch (CustomerNotCreatedException|PayrexException|MissingSecretKeyException $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 422);
        }
    }
}
