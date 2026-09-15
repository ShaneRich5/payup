<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BillRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Tax and tip are optional on the form but always stored, so default them
     * before validation rather than making every rule and cast nullable.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'tax' => $this->filled('tax') ? $this->input('tax') : '0',
            'tip' => $this->filled('tip') ? $this->input('tip') : '0',
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'tax' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'tip' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'items.*.modifiers' => ['sometimes', 'array', 'max:20'],
            'items.*.modifiers.*.description' => ['required', 'string', 'max:255'],
            'items.*.modifiers.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:-99999.99', 'max:99999.99'],
        ];
    }

    /**
     * The validated payload, narrowed to the shape the bill actions accept.
     *
     * @return array{title: string, occurred_on: string, tax: string, tip: string, items: array<int, array{description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>}
     */
    public function billData(): array
    {
        $validated = $this->validated('items');
        $count = is_array($validated) ? count($validated) : 0;

        $items = [];

        for ($index = 0; $index < $count; $index++) {
            $modifiersInput = $this->input("items.{$index}.modifiers", []);
            $modifierCount = is_array($modifiersInput) ? count($modifiersInput) : 0;

            $modifiers = [];

            for ($modifierIndex = 0; $modifierIndex < $modifierCount; $modifierIndex++) {
                $modifiers[] = [
                    'description' => $this->string("items.{$index}.modifiers.{$modifierIndex}.description")->toString(),
                    'amount' => $this->string("items.{$index}.modifiers.{$modifierIndex}.amount")->toString(),
                ];
            }

            $items[] = [
                'description' => $this->string("items.{$index}.description")->toString(),
                'quantity' => $this->integer("items.{$index}.quantity"),
                'unit_price' => $this->string("items.{$index}.unit_price")->toString(),
                'modifiers' => $modifiers,
            ];
        }

        return [
            'title' => $this->string('title')->toString(),
            'occurred_on' => $this->string('occurred_on')->toString(),
            'tax' => $this->string('tax')->toString(),
            'tip' => $this->string('tip')->toString(),
            'items' => $items,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'name',
            'occurred_on' => 'date',
            'items' => 'items',
            'items.*.description' => 'item name',
            'items.*.quantity' => 'quantity',
            'items.*.unit_price' => 'price',
            'items.*.modifiers.*.description' => 'modifier name',
            'items.*.modifiers.*.amount' => 'modifier amount',
        ];
    }
}
