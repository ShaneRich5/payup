<?php

namespace App\Models;

use Database\Factories\BillItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $bill_id
 * @property string $description
 * @property int $quantity
 * @property int $unit_price_cents
 * @property int $total_cents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Bill $bill
 * @property-read Collection<int, BillItemModifier> $modifiers
 */
#[Fillable(['description', 'quantity', 'unit_price_cents', 'total_cents'])]
class BillItem extends Model
{
    /** @use HasFactory<BillItemFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<Bill, $this>
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /**
     * @return HasMany<BillItemModifier, $this>
     */
    public function modifiers(): HasMany
    {
        return $this->hasMany(BillItemModifier::class);
    }

    /**
     * Recalculate this item's stored total from its price, quantity, and
     * modifiers. Mirrors Bill::recalculateTotals() — same reasoning: totals are
     * stored columns, not derived on read, so every write path that changes the
     * inputs has to remember to call this before saving.
     */
    public function recalculateTotal(): void
    {
        $this->total_cents = $this->unit_price_cents * $this->quantity
            + (int) $this->modifiers()->sum('amount_cents');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }
}
