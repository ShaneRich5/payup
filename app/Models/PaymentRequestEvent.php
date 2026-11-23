<?php

namespace App\Models;

use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry in a payment request's activity log. Written by the actions that
 * change a request; shown to the owner, never to the payer.
 *
 * @property string $id
 * @property string $payment_request_id
 * @property string|null $reminder_id
 * @property PaymentRequestEventType $type
 * @property PaymentRequestEventActor $actor
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentRequest $paymentRequest
 */
#[Fillable(['reminder_id', 'type', 'actor', 'ip_address', 'user_agent', 'metadata'])]
class PaymentRequestEvent extends Model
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
            'type' => PaymentRequestEventType::class,
            'actor' => PaymentRequestEventActor::class,
            'metadata' => 'array',
        ];
    }
}
