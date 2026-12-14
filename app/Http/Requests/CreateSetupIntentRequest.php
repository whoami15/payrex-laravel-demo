<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

class CreateSetupIntentRequest extends FormRequest
{
    /**
     * Setup intents support GCash and Maya; PayRex is still building card support.
     */
    public const SUPPORTED_PAYMENT_METHODS = [
        PaymentMethodType::GCash,
        PaymentMethodType::Maya,
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'payment_methods' => ['required', 'array', 'min:1'],
            'payment_methods.*' => ['string', Rule::in(self::SUPPORTED_PAYMENT_METHODS)],
        ];
    }
}
