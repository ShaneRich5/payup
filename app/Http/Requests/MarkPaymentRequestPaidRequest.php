<?php

namespace App\Http\Requests;

use App\PaymentProvider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Recording money received against a payment request, from the web or the
 * API. `amount` (dollars) is optional: left out, the whole of what's still
 * owed is recorded. Ownership is checked by the controller.
 */
class MarkPaymentRequestPaidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_method' => ['nullable', Rule::enum(PaymentProvider::class)],
            'amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999.99'],
        ];
    }

    public function paymentMethod(): ?PaymentProvider
    {
        return $this->filled('payment_method')
            ? PaymentProvider::from($this->string('payment_method')->toString())
            : null;
    }

    /**
     * The amount in integer cents, or null for "everything still owed".
     */
    public function amountCents(): ?int
    {
        return $this->filled('amount')
            ? (int) round(((float) $this->input('amount')) * 100)
            : null;
    }
}
