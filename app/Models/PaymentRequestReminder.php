<?php

namespace App\Models;

use App\PaymentRequestReminderChannel;
use App\PaymentRequestReminderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One nudge to a payer about a request, on one channel.
 *
 * @property string $id
 * @property string $payment_request_id
 * @property PaymentRequestReminderChannel $channel
 * @property PaymentRequestReminderStatus $status
 * @property string|null $external_id
 * @property Carbon $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentRequest $paymentRequest
 */
#[Fillable(['channel', 'status', 'external_id', 'sent_at', 'delivered_at'])]
class PaymentRequestReminder extends Model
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
            'channel' => PaymentRequestReminderChannel::class,
            'status' => PaymentRequestReminderStatus::class,
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }
}
