<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\ProcessedWebhookEvent;
use Illuminate\Support\Facades\Log;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;

class LogWebhookReceived
{
    public function handle(WebhookReceived $event): void
    {
        $eventId = $event->id();
        $rawType = $event->payload['type'] ?? null;
        $knownType = $event->eventType();
        $eventType = $knownType !== null ? $knownType->value : (is_string($rawType) ? $rawType : 'unknown');

        Log::info('PayRex webhook received', [
            'type' => $eventType,
            'livemode' => $event->isLiveMode(),
            'event_id' => $eventId,
        ]);

        if ($eventId === null || $eventId === '') {
            return;
        }

        $data = $event->payload['data'] ?? null;
        $resourceId = is_array($data) && is_string($data['id'] ?? null) ? $data['id'] : null;

        ProcessedWebhookEvent::query()->createOrFirst(
            ['event_id' => $eventId],
            [
                'event_type' => $eventType,
                'resource_id' => $resourceId,
                'payload' => $event->payload,
                'processed_at' => now(),
            ],
        );
    }
}
