<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LegionHQ\LaravelPayrex\Enums\RefundReason;

class StoreRefundRequest extends FormRequest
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
            'payment_id' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'decimal:0,2', 'min:1', 'max:59999999.99'],
            'reason' => ['required', 'string', Rule::enum(RefundReason::class)],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
