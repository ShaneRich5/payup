<?php

namespace App\Models;

use Database\Factories\RecipientFactory;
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
 * Someone who may owe money. Deliberately not a User: a person receiving a
 * payment request never has to register. Recipients belong to the user who
 * created them and are reused across that user's bills.
 *
 * One recipient per user may be the user themselves (`is_self`), so the owner
 * can take a share of a bill. That one is included when a bill is allocated,
 * but never sent a payment request.
 *
 * @property string $id
 * @property string $owner_id
 * @property bool $is_self
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Bill> $bills
 * @property-read User $owner
 */
#[Fillable(['name', 'email', 'phone'])]
class Recipient extends Model
{
    /** @use HasFactory<RecipientFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsToMany<Bill, $this>
     */
    public function bills(): BelongsToMany
    {
        return $this->belongsToMany(Bill::class)->withTimestamps();
    }

    /**
     * Every request this person has been sent, across the owner's bills.
     *
     * @return HasMany<PaymentRequest, $this>
     */
    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class);
    }

    public function isReachable(): bool
    {
        return $this->email !== null || $this->phone !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_self' => 'boolean',
        ];
    }
}
