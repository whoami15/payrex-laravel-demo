<?php

declare(strict_types=1);

namespace App\Http\Controllers\Feature;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class PaginationController
{
    public function index(Request $request): Response
    {
        $limit = min(max($request->integer('limit', 10), 1), 100);
        $name = $request->string('name')->toString() ?: null;
        $email = $request->string('email')->toString() ?: null;

        return Inertia::render('Features/Pagination', [
            'customers' => Inertia::defer(function () use ($limit, $email, $name): mixed {
                try {
                    return Payrex::customers()->paginate(
                        perPage: $limit,
                        email: $email,
                        name: $name,
                    )->withQueryString();
                } catch (PayrexException|MissingSecretKeyException $exception) {
                    return [
                        'data' => [],
                        'per_page' => $limit,
                        'next_page_url' => null,
                        'prev_page_url' => null,
                        'error' => $exception->getMessage(),
                    ];
                }
            }),
            'filters' => [
                'name' => $name,
                'email' => $email,
                'limit' => $limit,
            ],
        ]);
    }
}
