<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreRefundRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class RefundController
{
    public function create(string $id): Response|RedirectResponse
    {
        try {
            $payment = Payrex::payments()->retrieve($id);

            return Inertia::render('Refunds/Create', [
                'payment' => $payment->toArray(),
            ]);
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('payment-intents.index');
        }
    }

    public function store(StoreRefundRequest $request): RedirectResponse
    {
        /** @var array{payment_id: string, amount: float|int|numeric-string, reason: string, remarks?: string|null} $validated */
        $validated = $request->validated();

        try {
            Payrex::refunds()->create(
                paymentId: $validated['payment_id'],
                amount: (int) round($validated['amount'] * 100),
                reason: $validated['reason'],
                remarks: $validated['remarks'] ?? null,
            );

            Inertia::flash('message', 'Refund created.');

            return redirect()->route('payments.show', $validated['payment_id']);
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
}
