<?php

namespace App\Models;

use Database\Factories\BillItemSplitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One recipient's share of one bill item, stored as the resolved amount rather
 * than a percentage or a share count — see docs/split-math.md.
 *
 * @property string $id
 * @property string $bill_item_id
 * @property string $recipient_id
 * @property int $amount_cents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BillItem $billItem
 * @property-read Recipient $recipient
 */
#[Fillable(['recipient_id', 'amount_cents'])]
class BillItemSplit extends Model
{
    /** @use HasFactory<BillItemSplitFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<BillItem, $this>
     */
    public function billItem(): BelongsTo
    {
        return $this->belongsTo(BillItem::class);
    }

    /**
     * @return BelongsTo<Recipient, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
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
