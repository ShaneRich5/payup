<?php

namespace App\Models;

use App\PaymentProvider;
use Database\Factories\PaymentMethodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A user's info for *receiving* money — a public handle or link, never a
 * credential. Shown to a bill's recipients so they know how to pay the owner
 * back; never exposed to anyone outside a shared bill.
 *
 * @property string $id
 * @property string $user_id
 * @property PaymentProvider $provider
 * @property string $handle
 * @property string|null $label
 * @property int $position
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable(['provider', 'handle', 'label'])]
class PaymentMethod extends Model
{
    /** @use HasFactory<PaymentMethodFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Make this the user's one default payment method, demoting any other.
     * Wrapped in a transaction so a method is never left without a default, or
     * briefly with two, if the second write fails.
     */
    public function markAsDefault(): void
    {
        DB::transaction(function (): void {
            $this->user->paymentMethods()
                ->where('id', '!=', $this->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $this->forceFill(['is_default' => true])->save();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'position' => 'integer',
            'is_default' => 'boolean',
        ];
    }
}
