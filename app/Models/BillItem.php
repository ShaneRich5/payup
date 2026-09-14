<?php

namespace App\Models;

use Database\Factories\BillItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
