<?php

namespace App\Http\Requests;

use App\Models\Bill;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class BillRecipientRequest extends FormRequest
{
    /**
     * Checked before validation, so someone else's bill is a 404 rather than
     * a list of validation errors about it.
     */
    public function authorize(): Response
    {
        /** @var Bill $bill */
        $bill = $this->route('bill');

        return Gate::inspect('update', $bill);
    }

    /**
     * Trim before validating so the lookup, the duplicate check, and the stored
     * value all agree on what the name is.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => $this->string('name')->trim()->toString()]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    /**
     * The validated person, narrowed to the shape AddRecipientToBill accepts.
     *
     * @return array{name: string, email: ?string, phone: ?string}
     */
    public function recipientDetails(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'email' => $this->string('email')->toString() ?: null,
            'phone' => $this->string('phone')->toString() ?: null,
        ];
    }

    /**
     * A name already in the address book is reused rather than rejected — that is
     * the point of recipients. Only adding the same person to the same bill twice
     * is an error.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('name')) {
                    return;
                }

                $recipient = $this->user()->recipients()
                    ->where('name', $this->string('name')->toString())
                    ->first();

                if ($recipient?->bills()->whereKey($this->route('bill'))->exists()) {
                    $validator->errors()->add('name', 'They are already splitting this bill.');
                }
            },
        ];
    }
}
