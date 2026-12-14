<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\StatementDescriptor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

class StorePaymentIntentRequest extends FormRequest
{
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
            'amount' => ['required', 'decimal:0,2', 'min:20', 'max:59999999.99'],
            'description' => ['required', 'string', 'max:255'],
            'payment_methods' => ['required', 'array', 'min:1'],
            'payment_methods.*' => ['string', Rule::enum(PaymentMethodType::class)],
            'capture_type' => ['nullable', 'string', Rule::enum(CaptureType::class)],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'statement_descriptor' => ['nullable', 'string', new StatementDescriptor],
            'metadata' => ['nullable', 'array'],
            'metadata.*' => ['nullable', 'string', 'max:500'],
        ];
    }
}
