<?php

namespace App\Models;

use Database\Factories\BillFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $owner_id
 * @property string $title
 * @property Carbon $occurred_on
 * @property string $currency
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $tip_cents
 * @property int $total_cents
 * @property string|null $receipt_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, BillItem> $items
 * @property-read Collection<int, Recipient> $recipients
 * @property-read int|null $recipients_count
 * @property-read User $owner
 */
#[Fillable(['title', 'occurred_on', 'currency', 'tax_cents', 'tip_cents', 'receipt_path'])]
class Bill extends Model
{
    /** @use HasFactory<BillFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<BillItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class);
    }

    /**
     * Who is splitting this bill. Recipients are reusable across bills, so this
     * is a pivot rather than rows owned by the bill.
     *
     * @return BelongsToMany<Recipient, $this>
     */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Recipient::class)->withTimestamps();
    }

    /**
     * Recalculate the stored money columns from the current items. Totals are
     * stored rather than derived so a finalized bill keeps the figures it was
     * sent with, but that means every write path has to come back through here.
     */
    public function recalculateTotals(): void
    {
        $subtotal = $this->items()->sum('total_cents');

        $this->subtotal_cents = (int) $subtotal;
        $this->total_cents = (int) $subtotal + $this->tax_cents + $this->tip_cents;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'tip_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }
}
