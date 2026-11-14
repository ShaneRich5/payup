<?php

namespace App\Http\Resources;

use App\BillModifierCalculationType;
use App\Models\BillModifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A bill-level fee, discount or charge. `value` is the number as entered (a
 * dollar amount or a rate); `amount_cents` is the signed money it resolved to.
 *
 * @mixin BillModifier
 */
class BillModifierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'calculation_type' => $this->calculation_type->value,
            'operation' => $this->operation->value,
            'stage_applied_to' => $this->stage_applied_to->value,
            'value' => $this->displayValue(),
            'amount_cents' => $this->amount_cents,
        ];
    }

    /**
     * A fixed amount keeps two decimal places; a percentage drops the
     * trailing zeros its decimal column pads it with — the same form the bill
     * edit form takes, so a client can send it straight back.
     */
    private function displayValue(): string
    {
        if ($this->calculation_type === BillModifierCalculationType::Fixed) {
            return number_format((float) $this->value, 2, '.', '');
        }

        return rtrim(rtrim($this->value, '0'), '.');
    }
}
