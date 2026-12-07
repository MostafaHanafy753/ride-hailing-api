<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The provider's payload shape. Signature verification happens in middleware,
 * before validation, so an unsigned body never reaches the validator.
 */
final class PaymentWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id' => ['required', 'string', 'max:128'],
            'type' => ['required', 'string', 'max:64'],
            'data' => ['required', 'array'],
            'data.trip_id' => ['required', 'integer'],
            'data.status' => ['required', 'string', 'max:32'],
            'data.amount_minor' => ['nullable', 'integer', 'min:0'],
            'data.currency' => ['nullable', 'string', 'size:3'],
        ];
    }
}
