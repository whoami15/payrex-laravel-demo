<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class PaymentController
{
    public function show(string $id): Response|RedirectResponse
    {
        try {
            $payment = Payrex::payments()->retrieve($id);

            return Inertia::render('Payments/Show', [
                'payment' => $payment->toArray(),
                // PayRex can't refund a QR Ph payment
                'isRefundable' => $payment->refundableAmount() > 0 && $payment->paymentMethodType() !== PaymentMethodType::QrPh,
                'isPartiallyRefunded' => $payment->isPartiallyRefunded(),
                'isFullyRefunded' => $payment->isFullyRefunded(),
                'refundableAmount' => $payment->refundableAmount(),
                'qrph' => $payment->qrph()?->toArray(),
            ]);
        } catch (PayrexException|MissingSecretKeyException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('dashboard');
        }
    }
}
