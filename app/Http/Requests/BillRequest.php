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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'merchant_name' => ['required', 'string', 'max:255'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'line_items' => ['required', 'array', 'min:1', 'max:100'],
            'line_items.*.name' => ['required', 'string', 'max:255'],
            'line_items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'line_items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
        ];
    }

    /**
     * The validated payload, narrowed to the shape CreateBill accepts.
     *
     * @return array{merchant_name: string, occurred_on: string, line_items: array<int, array{name: string, quantity: int, unit_price: string}>}
     */
    public function billData(): array
    {
        $validated = $this->validated('line_items');
        $count = is_array($validated) ? count($validated) : 0;

        $lineItems = [];

        for ($index = 0; $index < $count; $index++) {
            $lineItems[] = [
                'name' => $this->string("line_items.{$index}.name")->toString(),
                'quantity' => $this->integer("line_items.{$index}.quantity"),
                'unit_price' => $this->string("line_items.{$index}.unit_price")->toString(),
            ];
        }

        return [
            'merchant_name' => $this->string('merchant_name')->toString(),
            'occurred_on' => $this->string('occurred_on')->toString(),
            'line_items' => $lineItems,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'merchant_name' => 'merchant name',
            'occurred_on' => 'date',
            'line_items' => 'items',
            'line_items.*.name' => 'item name',
            'line_items.*.quantity' => 'quantity',
            'line_items.*.unit_price' => 'price',
        ];
    }
}
