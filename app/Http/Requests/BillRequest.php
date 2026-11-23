<?php

namespace App\Http\Requests;

use App\BillModifierCalculationType;
use App\BillModifierOperation;
use App\BillModifierStage;
use App\Models\Bill;
use App\Models\ReceiptUpload;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BillRequest extends FormRequest
{
    /**
     * Anyone signed in may create a bill. Changing one goes through
     * BillPolicy, before validation, so someone else's bill is a 404 and a
     * locked one is refused rather than validated.
     */
    public function authorize(): Response|bool
    {
        $bill = $this->route('bill');

        return $bill instanceof Bill ? Gate::inspect('update', $bill) : true;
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
            'items.*.id' => ['nullable', 'string'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'items.*.modifiers' => ['sometimes', 'array', 'max:20'],
            'items.*.modifiers.*.description' => ['required', 'string', 'max:255'],
            'items.*.modifiers.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:-99999.99', 'max:99999.99'],
            'modifiers' => ['sometimes', 'array', 'max:20'],
            'modifiers.*.name' => ['required', 'string', 'max:255'],
            'modifiers.*.calculation_type' => ['required', Rule::enum(BillModifierCalculationType::class)],
            'modifiers.*.operation' => ['required', Rule::enum(BillModifierOperation::class)],
            'modifiers.*.stage_applied_to' => ['required', Rule::enum(BillModifierStage::class)],
            'modifiers.*.value' => ['required', 'numeric', 'min:0'],
            // A scanned photo can be kept with a new bill; only the uploader's own.
            'receipt_upload_id' => [
                Rule::excludeIf($this->route('bill') instanceof Bill),
                'nullable',
                'ulid',
                Rule::exists('receipt_uploads', 'id')->where('user_id', $this->user()?->id),
            ],
        ];
    }

    /**
     * The scanned photo to keep with a new bill, if one was sent.
     */
    public function receiptUpload(): ?ReceiptUpload
    {
        $id = $this->validated('receipt_upload_id');

        return is_string($id)
            ? $this->user()->receiptUploads()->find($id)
            : null;
    }

    /**
     * A bill modifier's value means two different things depending on its
     * calculation type, so its bounds cannot be expressed as one rule: a fixed
     * amount is money (two decimal places, capped like every other price on a
     * bill), while a percentage is a rate (finer precision, never above 100).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ($this->modifierInput() as $index => $modifier) {
                    $type = BillModifierCalculationType::tryFrom($modifier['calculation_type']);

                    if ($type === null || ! is_numeric($modifier['value'])) {
                        continue;
                    }

                    $this->validateModifierValue($validator, $index, $type, $modifier['value']);
                }
            },
        ];
    }

    /**
     * The validated payload, narrowed to the shape the bill actions accept.
     * An item's `id` is passed through unchecked: UpdateBill only honours one
     * that belongs to the bill being updated, and CreateBill ignores it.
     *
     * @return array{title: string, occurred_on: string, tax: string, tip: string, items: array<int, array{id?: string|null, description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>, modifiers: array<int, array{name: string, calculation_type: string, operation: string, stage_applied_to: string, value: string}>}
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
                'id' => $this->filled("items.{$index}.id") ? $this->string("items.{$index}.id")->toString() : null,
                'description' => $this->string("items.{$index}.description")->toString(),
                'quantity' => $this->integer("items.{$index}.quantity"),
                'unit_price' => $this->string("items.{$index}.unit_price")->toString(),
                'modifiers' => $modifiers,
            ];
        }

        $billModifiers = [];

        foreach (array_keys($this->modifierInput()) as $index) {
            $billModifiers[] = [
                'name' => $this->string("modifiers.{$index}.name")->toString(),
                'calculation_type' => $this->string("modifiers.{$index}.calculation_type")->toString(),
                'operation' => $this->string("modifiers.{$index}.operation")->toString(),
                'stage_applied_to' => $this->string("modifiers.{$index}.stage_applied_to")->toString(),
                'value' => $this->string("modifiers.{$index}.value")->toString(),
            ];
        }

        return [
            'title' => $this->string('title')->toString(),
            'occurred_on' => $this->string('occurred_on')->toString(),
            'tax' => $this->string('tax')->toString(),
            'tip' => $this->string('tip')->toString(),
            'items' => $items,
            'modifiers' => $billModifiers,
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
            'modifiers.*.name' => 'modifier name',
            'modifiers.*.calculation_type' => 'modifier type',
            'modifiers.*.operation' => 'modifier direction',
            'modifiers.*.stage_applied_to' => 'modifier stage',
            'modifiers.*.value' => 'modifier value',
            'receipt_upload_id' => 'receipt photo',
        ];
    }

    /**
     * Add the type-specific bounds error for one modifier value, if any.
     */
    private function validateModifierValue(Validator $validator, int $index, BillModifierCalculationType $type, string $value): void
    {
        $key = "modifiers.{$index}.value";

        if ($type === BillModifierCalculationType::Fixed) {
            if (preg_match('/^\d+(\.\d{1,2})?$/', $value) !== 1) {
                $validator->errors()->add($key, __('The modifier value must not have more than 2 decimal places.'));
            } elseif ((float) $value > 99999.99) {
                $validator->errors()->add($key, __('The modifier value must not be greater than 99999.99.'));
            }

            return;
        }

        if (preg_match('/^\d+(\.\d{1,4})?$/', $value) !== 1) {
            $validator->errors()->add($key, __('The modifier value must not have more than 4 decimal places.'));
        } elseif ((float) $value > 100) {
            $validator->errors()->add($key, __('The modifier value must not be greater than 100.'));
        }
    }

    /**
     * The submitted bill modifiers, narrowed to the two fields the rules above
     * and billData() need, keyed by their submitted index.
     *
     * @return array<int, array{calculation_type: string, value: string}>
     */
    private function modifierInput(): array
    {
        $modifiers = $this->input('modifiers', []);

        if (! is_array($modifiers)) {
            return [];
        }

        $normalized = [];

        foreach (array_keys($modifiers) as $index) {
            if (! is_int($index)) {
                continue;
            }

            $normalized[$index] = [
                'calculation_type' => $this->string("modifiers.{$index}.calculation_type")->toString(),
                'value' => $this->string("modifiers.{$index}.value")->toString(),
            ];
        }

        return $normalized;
    }
}
