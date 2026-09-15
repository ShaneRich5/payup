<?php

namespace App\Models;

use App\Concerns\GeneratesShareToken;
use Database\Factories\PreviewLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A shareable, unauthenticated snapshot of the payment-methods preview mock —
 * an amount, a description, and whoever created it, at a public link. This is
 * deliberately not a `PaymentRequest`: there is no recipient, no status, and
 * nothing here is a real ask for money. See docs/decisions.md.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token
 * @property int $amount_cents
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable(['amount_cents', 'description'])]
class PreviewLink extends Model
{
    /** @use HasFactory<PreviewLinkFactory> */
    use GeneratesShareToken, HasFactory, HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
