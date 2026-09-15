<?php

namespace App\Models;

use Database\Factories\BillItemModifierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An addition or adjustment to one specific item — extra cheese, a size
 * upgrade, an item-specific discount. `amount_cents` may be negative for a
 * discount; the sign is stored as entered rather than a separate type column.
 *
 * @property string $id
 * @property string $bill_item_id
 * @property string $description
 * @property int $amount_cents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BillItem $billItem
 */
#[Fillable(['description', 'amount_cents'])]
class BillItemModifier extends Model
{
    /** @use HasFactory<BillItemModifierFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<BillItem, $this>
     */
    public function billItem(): BelongsTo
    {
        return $this->belongsTo(BillItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
        ];
    }
}
