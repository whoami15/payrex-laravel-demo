<script setup>
import { Head, useHttp } from '@inertiajs/vue3';
import { AlertTriangle } from 'lucide-vue-next';
import { shallowRef } from 'vue';
import CodeBlock from '@/components/CodeBlock.vue';
import FeatureHeader from '@/components/FeatureHeader.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/AppLayout.vue';

const breadcrumbs = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Feature Showcase' },
    { title: 'Error Handling' },
];

const http = useHttp({ type: '' });
const result = shallowRef(null);

function triggerError(type) {
    result.value = null;
    http.type = type;

    http.post('/features/error-handling/trigger', {
        onSuccess: (data) => {
            result.value = data;
        },
        onError: () => {
            result.value = { error: 'Request failed.' };
        },
    });
}
</script>

<template>
    <Head title="Error Handling" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="page-enter flex flex-1 flex-col gap-6 p-4">
            <FeatureHeader
                title="Error Handling"
                docs="guide/error-handling"
                controller="app/Http/Controllers/Feature/ErrorHandlingController.php"
            >
                The package provides typed exceptions for every API error and
                for connection failures. Each API exception carries PayRex's
                request ID and typed error codes.
            </FeatureHeader>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div class="space-y-6">
                    <div class="rounded-xl border bg-card">
                        <div class="flex items-start gap-4 p-6">
                            <div
                                class="flex size-12 shrink-0 items-center justify-center rounded-lg bg-muted"
                            >
                                <AlertTriangle
                                    class="size-6 text-muted-foreground"
                                />
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold">
                                    Trigger Errors
                                </h2>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Click to trigger real API errors and see how
                                    typed exceptions catch them.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2 border-t px-6 py-4">
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="http.processing"
                                @click="triggerError('not_found')"
                            >
                                <Spinner
                                    v-if="
                                        http.processing &&
                                        http.type === 'not_found'
                                    "
                                />
                                404 Not Found
                            </Button>
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="http.processing"
                                @click="triggerError('invalid_request')"
                            >
                                <Spinner
                                    v-if="
                                        http.processing &&
                                        http.type === 'invalid_request'
                                    "
                                />
                                400 Invalid Request
                            </Button>
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="http.processing"
                                @click="triggerError('route_not_found')"
                            >
                                <Spinner
                                    v-if="
                                        http.processing &&
                                        http.type === 'route_not_found'
                                    "
                                />
                                404 Unknown Endpoint
                            </Button>
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="http.processing"
                                @click="triggerError('connection')"
                            >
                                <Spinner
                                    v-if="
                                        http.processing &&
                                        http.type === 'connection'
                                    "
                                />
                                Connection Failure
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="result?.error"
                        class="rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900/50 dark:bg-red-950/50"
                    >
                        <p
                            class="mb-2 text-sm font-semibold text-red-800 dark:text-red-200"
                        >
                            Caught Exception
                        </p>
                        <pre
                            class="overflow-auto text-xs text-red-700 dark:text-red-300"
                            >{{ JSON.stringify(result.error, null, 2) }}</pre
                        >
                    </div>
                </div>

                <div class="space-y-4">
                    <CodeBlock
                        title="Exception Hierarchy"
                        lang="plaintext"
                        code="
PayrexException (base)
├── PayrexApiException (HTTP errors)
│   ├── AuthenticationException (401)
│   ├── InvalidRequestException (400 / 422)
│   ├── RateLimitException (429)
│   └── ResourceNotFoundException (404)
├── ApiConnectionException (no response)
├── ChargeUnconfirmedException (chargeWithPayrex() got no result)
├── InvalidStateException (uncapturable intent or zero refundable balance)
├── InvalidClientSecretException (malformed or mismatched client secret)
├── UnexpectedResponseException (2xx without a valid resource)
└── WebhookVerificationException (bad signature or timestamp)

Standalone domain/config exceptions:
├── MissingSecretKeyException (RuntimeException)
├── MissingWebhookSecretException (RuntimeException)
├── CustomerAlreadyCreatedException (LogicException)
└── CustomerNotCreatedException (LogicException)
                    "
                    />

                    <CodeBlock
                        title="Usage Pattern"
                        code="
use Illuminate\Validation\ValidationException;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Exceptions\{
    ApiConnectionException,
    InvalidRequestException,
    PayrexApiException,
    PayrexException,
    ResourceNotFoundException,
};

try {
    $paymentIntent = Payrex::paymentIntents()->create(
        amount: $amount,
        paymentMethods: ['card'],
    );
} catch (InvalidRequestException $exception) {
    // ['amount' => ['Provide a value greater than ...']]
    throw ValidationException::withMessages(
        $exception->errorsByParameter()
            ?: ['payment' => $exception->getMessage()],
    );
} catch (ResourceNotFoundException $exception) {
    $exception->hasErrorCode(ErrorCode::RouteNotFound); // or a raw string code
} catch (PayrexApiException $exception) {
    Log::error('PayRex request failed', [
        'status' => $exception->statusCode,
        'code' => $exception->firstError()?->rawCode(),
        'retryable' => $exception->isRetryable(),
        'request_id' => $exception->requestId,
    ]);
} catch (ApiConnectionException $exception) {
    // PayRex could not be reached
} catch (PayrexException $exception) {
    // Anything else, such as a 2xx response without a resource
}
                    "
                    />

                    <CodeBlock
                        title="Logging Successful Calls"
                        code="
use Illuminate\Http\Client\Events\ResponseReceived;

Event::listen(function (ResponseReceived $event) {
    if (! str_starts_with($event->request->url(), config('payrex.api_base_url'))) {
        return;
    }

    Log::info('PayRex response', [
        'url' => $event->request->url(),
        'status' => $event->response->status(),
        'request_id' => $event->response->header('X-Request-Id'),
    ]);
});
                    "
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
