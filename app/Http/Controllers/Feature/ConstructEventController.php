<?php

declare(strict_types=1);

namespace App\Http\Controllers\Feature;

use App\Http\Requests\GenerateWebhookSignatureRequest;
use App\Http\Requests\VerifyWebhookRequest;
use App\Models\ProcessedWebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use Symfony\Component\Finder\SplFileInfo;

class ConstructEventController
{
    public function index(): Response
    {
        $fixtures = collect(File::files(resource_path('fixtures/webhooks')))
            ->mapWithKeys(function (SplFileInfo $file): array {
                $type = Str::before($file->getFilename(), '.json');

                return [$type => json_decode($file->getContents(), true)];
            })
            ->sortKeys()
            ->all();

        return Inertia::render('Features/ConstructEvent', [
            'fixtures' => $fixtures,
        ]);
    }

    public function verify(VerifyWebhookRequest $request): JsonResponse
    {
        /** @var array{payload: string, signature: string, secret: string} $validated */
        $validated = $request->validated();

        try {
            $event = Payrex::constructEvent(
                payload: $validated['payload'],
                signatureHeader: $validated['signature'],
                secret: $validated['secret'],
            );

            $eventId = $event->id();
            $alreadyProcessed = $eventId !== null
                && ProcessedWebhookEvent::query()->where('event_id', $eventId)->exists();

            return response()->json([
                'success' => true,
                'event_type' => $event->eventType()?->value,
                'event_id' => $eventId,
                'is_live_mode' => $event->isLiveMode(),
                'data_type' => class_basename($event->data()),
                'duplicate_check' => $alreadyProcessed
                    ? 'already recorded in processed_webhook_events'
                    : 'not yet processed (read-only sandbox check)',
            ]);
        } catch (WebhookVerificationException|UnexpectedResponseException $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
                'exception_type' => class_basename($exception),
            ]);
        }
    }

    public function generateSignature(GenerateWebhookSignatureRequest $request): JsonResponse
    {
        /** @var array{payload: string, secret: string} $validated */
        $validated = $request->validated();

        $timestamp = now()->timestamp;
        $signature = hash_hmac('sha256', "{$timestamp}.{$validated['payload']}", $validated['secret']);

        return response()->json([
            'signature' => "t={$timestamp},te={$signature},li=",
        ]);
    }
}
