<?php

namespace App\Http\Resources;

use App\Actions\BuildPaymentRequestBreakdown;
use App\Models\PaymentRequest;
use App\PaymentRequestStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment request as its owner sees it from the bill: who it asks, the
 * frozen amount, its status, the public link to share, and what it is for.
 *
 * @mixin PaymentRequest
 */
class BillPaymentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bill_id' => $this->bill_id,
            'recipient' => [
                'id' => $this->recipient->id,
                'name' => $this->recipient->name,
            ],
            'amount_cents' => $this->amount_cents,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method?->value,
            'url' => route('payment-requests.show', $this->token),
            'breakdown' => $this->status === PaymentRequestStatus::Cancelled
                ? null
                : app(BuildPaymentRequestBreakdown::class)->handle($this->resource),
            'sent_at' => $this->sent_at->toIso8601String(),
            'viewed_at' => $this->viewed_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
