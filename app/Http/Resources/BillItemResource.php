<?php

namespace App\Http\Resources;

use App\Models\BillItem;
use App\Models\BillItemModifier;
use App\Models\BillItemSplit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BillItem
 */
class BillItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price_cents' => $this->unit_price_cents,
            'total_cents' => $this->total_cents,
            'modifiers' => $this->whenLoaded('modifiers', fn () => $this->modifiers->map(fn (BillItemModifier $modifier): array => [
                'id' => $modifier->id,
                'description' => $modifier->description,
                'amount_cents' => $modifier->amount_cents,
            ])),
            'splits' => $this->whenLoaded('splits', fn () => $this->splits->map(fn (BillItemSplit $split): array => [
                'recipient_id' => $split->recipient_id,
                'amount_cents' => $split->amount_cents,
                'shares' => $split->shares,
            ])),
        ];
    }
}
