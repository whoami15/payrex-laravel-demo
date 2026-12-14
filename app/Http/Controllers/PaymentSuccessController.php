<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LegionHQ\LaravelPayrex\Exceptions\InvalidClientSecretException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

class PaymentSuccessController
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        try {
            $paymentIntent = Payrex::paymentIntents()->retrieveByClientSecret(
                $request->string('payment_intent_client_secret')->value(),
            );
        } catch (InvalidClientSecretException) {
            Inertia::flash('message', 'Invalid payment session.')->flash('type', 'error');

            return redirect()->route('elements.index');
        } catch (PayrexException $exception) {
            Inertia::flash('message', $exception->getMessage())->flash('type', 'error');

            return redirect()->route('elements.index');
        }

        return Inertia::render('Elements/Success', [
            'paymentIntent' => $paymentIntent->toArray(),
            'status' => $paymentIntent->status?->value,
        ]);
    }
}
