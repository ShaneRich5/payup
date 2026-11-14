<?php

namespace App\Http\Requests;

use App\BillItemSplitMode;
use App\Concerns\MapsBillInput;
use App\Models\Bill;
use App\Models\BillItem;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Who one item is assigned to, and how its total is divided.
 *
 * - `even` (the default, the one-tap flow): `recipient_ids`.
 * - `shares`: `splits[]` of `{recipient_id, shares}`, integer weights.
 * - `amounts`: `splits[]` of `{recipient_id, amount}`, in dollars.
 */
class BillItemSplitRequest extends FormRequest
{
    use MapsBillInput;

    /**
     * Checked before validation, so someone else's bill is a 404 rather than
     * a list of validation errors about it.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->bill());
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('mode')) {
            $this->merge(['mode' => BillItemSplitMode::Even->value]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $onBill = Rule::in($this->bill()->recipients()->pluck('recipients.id'));

        return [
            'mode' => ['required', Rule::enum(BillItemSplitMode::class)],
            'recipient_ids' => ['exclude_unless:mode,even', 'present', 'array'],
            'recipient_ids.*' => ['string', 'distinct', $onBill],
            'splits' => ['exclude_if:mode,even', 'present', 'array'],
            'splits.*.recipient_id' => ['required', 'string', 'distinct', $onBill],
            'splits.*.shares' => ['exclude_unless:mode,shares', 'required', 'integer', 'min:0', 'max:99'],
            'splits.*.amount' => ['exclude_unless:mode,amounts', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
        ];
    }

    /**
     * Exact amounts may leave part of the item to the owner, but may never
     * add up to more than the item cost.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->mode() !== BillItemSplitMode::Amounts) {
                    return;
                }

                $item = $this->billItem();

                if ($item !== null && array_sum($this->values()) > max($item->total_cents, 0)) {
                    $validator->errors()->add('splits', __('The amounts add up to more than this item costs.'));
                }
            },
        ];
    }

    public function mode(): BillItemSplitMode
    {
        return BillItemSplitMode::from($this->string('mode')->toString());
    }

    /**
     * The validated input narrowed to one shape for every mode: recipient id
     * => weight (even: 1 each; shares: the weight) or => cents (amounts).
     *
     * @return array<string, int>
     */
    public function values(): array
    {
        if ($this->mode() === BillItemSplitMode::Even) {
            /** @var array<int, string> $recipientIds */
            $recipientIds = $this->input('recipient_ids', []);

            return array_fill_keys($recipientIds, 1);
        }

        /** @var array<int, array{recipient_id: string, shares?: int|string, amount?: string}> $splits */
        $splits = $this->input('splits', []);

        $values = [];

        foreach ($splits as $split) {
            $values[$split['recipient_id']] = $this->mode() === BillItemSplitMode::Shares
                ? (int) ($split['shares'] ?? 0)
                : $this->toCents((string) ($split['amount'] ?? '0'));
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'splits.*.recipient_id' => 'person',
            'splits.*.shares' => 'shares',
            'splits.*.amount' => 'amount',
        ];
    }

    private function bill(): Bill
    {
        /** @var Bill $bill */
        $bill = $this->route('bill');

        return $bill;
    }

    private function billItem(): ?BillItem
    {
        $itemId = $this->route('item');

        return is_string($itemId) ? $this->bill()->items()->whereKey($itemId)->first() : null;
    }
}
