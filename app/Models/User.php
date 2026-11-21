<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property bool $wants_request_digest
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUlids, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * A deleted account takes its receipt photos with it. The rows cascade in
     * the database, but files on disk have to be removed here.
     */
    protected static function booted(): void
    {
        static::deleted(function (User $user): void {
            ReceiptUpload::disk()->deleteDirectory(ReceiptUpload::directoryFor($user));
        });
    }

    /**
     * @return HasMany<Bill, $this>
     */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class, 'owner_id');
    }

    /**
     * The user's reusable address book of people who may owe them money.
     *
     * @return HasMany<Recipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(Recipient::class, 'owner_id');
    }

    /**
     * The user's own entry in their address book, created the first time they
     * put themselves on a bill. It shares in a bill's allocation like anyone
     * else but is never sent a payment request — see docs/decisions.md.
     *
     * Named after the user; if they already have someone saved under exactly
     * that name, "(you)" is appended so the two never collide.
     */
    public function selfRecipient(): Recipient
    {
        $existing = $this->recipients()->where('is_self', true)->first();

        if ($existing !== null) {
            return $existing;
        }

        $name = $this->recipients()->where('name', $this->name)->exists()
            ? "{$this->name} (you)"
            : $this->name;

        $recipient = $this->recipients()->make(['name' => $name]);
        $recipient->is_self = true;
        $recipient->save();

        return $recipient;
    }

    /**
     * How this user can be paid back, ordered the way they should display.
     *
     * @return HasMany<PaymentMethod, $this>
     */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class)->orderBy('position');
    }

    /**
     * Every request this user has sent, across all their bills.
     *
     * @return HasMany<PaymentRequest, $this>
     */
    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class, 'owner_id');
    }

    /**
     * Shareable snapshots of this user's payment-methods preview.
     *
     * @return HasMany<PreviewLink, $this>
     */
    public function previewLinks(): HasMany
    {
        return $this->hasMany(PreviewLink::class)->latest();
    }

    /**
     * Receipt photos scanned but not yet attached to a bill.
     *
     * @return HasMany<ReceiptUpload, $this>
     */
    public function receiptUploads(): HasMany
    {
        return $this->hasMany(ReceiptUpload::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'wants_request_digest' => 'boolean',
        ];
    }
}
