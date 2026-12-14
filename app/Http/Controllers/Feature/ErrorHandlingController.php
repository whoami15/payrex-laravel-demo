<?php

declare(strict_types=1);

namespace App\Http\Controllers\Feature;

use App\Http\Requests\TriggerErrorRequest;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;

class ErrorHandlingController
{
    public function index(): Response
    {
        return Inertia::render('Features/ErrorHandling');
    }

    public function trigger(TriggerErrorRequest $request): JsonResponse
    {
        /** @var string $type */
        $type = $request->validated('type');

        try {
            match ($type) {
                'invalid_request' => Payrex::paymentIntents()->create(amount: -1, paymentMethods: ['card']),
                'route_not_found' => Payrex::request('GET', '/payouts'),
                'connection' => $this->unreachableClient()->customers()->list(),
                default => Payrex::customers()->retrieve('cus_nonexistent_id'),
            };

            return response()->json(['error' => null]);
        } catch (PayrexApiException $exception) {
            return response()->json([
                'error' => [
                    'type' => class_basename($exception),
                    'message' => $exception->getMessage(),
                    'status_code' => $exception->statusCode,
                    'is_retryable' => $exception->isRetryable(),
                    'request_id' => $exception->requestId,
                    'error_code' => $exception->firstError()?->rawCode(),
                    'errors' => $exception->errors,
                    'errors_by_parameter' => $exception->errorsByParameter(),
                ],
            ]);
        } catch (ApiConnectionException|MissingSecretKeyException $exception) {
            return response()->json([
                'error' => [
                    'type' => class_basename($exception),
                    'message' => $exception->getMessage(),
                    'status_code' => null,
                ],
            ]);
        }
    }

    /**
     * A client pointed at a port nothing listens on, to show a connection failure.
     */
    protected function unreachableClient(): PayrexClient
    {
        $secretKey = (string) config('payrex.secret_key');

        return PayrexClient::make(
            secretKey: $secretKey !== '' ? $secretKey : 'sk_test_unreachable',
            baseUrl: 'http://127.0.0.1:9',
            connectTimeout: 2,
        );
    }
}
