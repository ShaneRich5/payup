<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class BillRecipientRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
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
