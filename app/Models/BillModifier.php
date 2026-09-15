<?php

namespace App\Models;

use App\BillModifierCalculationType;
use App\BillModifierOperation;
use App\BillModifierStage;
use Database\Factories\BillModifierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A bill-level calculation instruction — a promo discount, a delivery fee, a
 * large-party gratuity. Unlike a `BillItemModifier`, which belongs to one
 * person's order, this changes what the whole table owes and has to be
 * allocated across recipients.
 *
 * `value` is the number the owner typed: dollars for a `Fixed` modifier, a
 * percentage rate for a `Percentage` one. Direction lives in `operation`
 * rather than in the sign of `value` — see the class docblock on
 * `BillModifierOperation`.
 *
 * @property string $id
 * @property string $bill_id
 * @property string $name
 * @property BillModifierCalculationType $calculation_type
 * @property BillModifierOperation $operation
 * @property BillModifierStage $stage_applied_to
 * @property string $value
 * @property int $amount_cents
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Bill $bill
 */
#[Fillable(['name', 'calculation_type', 'operation', 'stage_applied_to', 'value', 'amount_cents', 'sort_order'])]
class BillModifier extends Model
{
    /** @use HasFactory<BillModifierFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<Bill, $this>
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /**
     * The signed cents this modifier contributes to its stage, resolved against
     * the base for that stage. Rounded once, here — the result is what gets
     * stored in `amount_cents` and what recipients are allocated a share of.
     */
    public function resolveAmountCents(int $baseCents): int
    {
        return $this->operation->sign()
            * $this->calculation_type->resolve($this->value, $baseCents);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'calculation_type' => BillModifierCalculationType::class,
            'operation' => BillModifierOperation::class,
            'stage_applied_to' => BillModifierStage::class,
            'value' => 'decimal:4',
            'amount_cents' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
