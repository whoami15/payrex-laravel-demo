<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreWebhookEndpointRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class WebhookManagementController
{
    public function index(Request $request): Response
    {
        $after = $request->string('after')->toString() ?: null;
        $url = $request->string('url')->toString() ?: null;
        $description = $request->string('description')->toString() ?: null;
        $limit = min(max($request->integer('limit', 10), 1), 100);

        return Inertia::render('Webhooks/Index', [
            'webhooks' => Inertia::defer(function () use ($limit, $after, $url, $description): array {
                try {
                    // The arrays of a webhook endpoint and of a list never contain secret_key.
                    return Payrex::webhooks()->list(
                        limit: $limit,
                        after: $after,
                        url: $url,
                        description: $description,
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
                'url' => $url,
                'description' => $description,
                'limit' => $limit,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Webhooks/Create', [
            'availableEvents' => array_column(WebhookEventType::cases(), 'value'),
        ]);
    }

    public function store(StoreWebhookEndpointRequest $request): RedirectResponse
    {
        /** @var array{url: string, events: list<string>, description?: string|null} $validated */
        $validated = $request->validated();

        try {
            $webhook = Payrex::webhooks()->create(
                url: $validated['url'],
                events: $validated['events'],
                description: $validated['description'] ?? null,
            );

            Inertia::flash('message', 'Webhook endpoint created. Copy its secret now: this page shows it only once.')
                ->flash('webhookSecret', $webhook->secretKey());

            return redirect()->route('webhooks.show', $webhook->id);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function show(string $id): Response|RedirectResponse
    {
        try {
            $webhook = Payrex::webhooks()->retrieve($id);

            return Inertia::render('Webhooks/Show', [
                'webhook' => $webhook->toArray(),
            ]);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('webhooks.index');
        }
    }

    public function toggle(string $id): RedirectResponse
    {
        try {
            $webhook = Payrex::webhooks()->retrieve($id);

            if ($webhook->isEnabled()) {
                Payrex::webhooks()->disable($id);
                $message = 'Webhook endpoint disabled.';
            } else {
                Payrex::webhooks()->enable($id);
                $message = 'Webhook endpoint enabled.';
            }

            Inertia::flash('message', $message);

            return back();
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }

    public function destroy(string $id): RedirectResponse
    {
        if (! config('demo.allow_webhook_delete', true)) {
            Inertia::flash('message', 'Webhook deletion is disabled on this hosted demo instance.')->flash('type', 'warning');

            return back();
        }

        try {
            Payrex::webhooks()->delete($id);

            Inertia::flash('message', 'Webhook endpoint deleted.');

            return redirect()->route('webhooks.index');
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return back();
        }
    }
}
