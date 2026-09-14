<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParticipantRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trim before validating so the uniqueness check and the stored value agree.
     * Otherwise " Alex " passes a check against an existing "Alex", then collides
     * with the database's unique index.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('display_name')) {
            $this->merge([
                'display_name' => $this->string('display_name')->trim()->toString(),
            ]);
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
            'display_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('participants')->where(
                    fn ($query) => $query->where('bill_id', (int) $this->route('bill'))
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'display_name' => 'name',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'display_name.unique' => 'Someone on this bill already goes by that name.',
        ];
    }
}
