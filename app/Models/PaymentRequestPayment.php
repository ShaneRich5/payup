<?php

namespace App\Models;

use App\PaymentProvider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One amount the owner recorded as received against a payment request.
 *
 * @property string $id
 * @property string $payment_request_id
 * @property int $amount_cents
 * @property PaymentProvider|null $payment_method
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentRequest $paymentRequest
 */
#[Fillable(['amount_cents', 'payment_method'])]
class PaymentRequestPayment extends Model
{
    use HasUlids;

    /**
     * @return BelongsTo<PaymentRequest, $this>
     */
    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'payment_method' => PaymentProvider::class,
        ];
    }
}
