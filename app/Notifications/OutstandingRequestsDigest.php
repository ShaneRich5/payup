<?php

namespace App\Notifications;

use App\Models\PaymentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Number;

/**
 * The organizer's weekly nudge: requests that have been waiting a while, one
 * line each, linking back to the bill to chase or mark paid. Deliberately a
 * list of requests, never a per-person total across bills.
 */
class OutstandingRequestsDigest extends Notification
{
    use Queueable;

    /**
     * @param  Collection<int, PaymentRequest>  $paymentRequests
     */
    public function __construct(public Collection $paymentRequests)
    {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = $this->paymentRequests->count();

        $message = (new MailMessage)
            ->subject(trans_choice(':count request is still unpaid|:count requests are still unpaid', $count, ['count' => $count]))
            ->line(trans_choice('This one has been waiting a few days:|These have been waiting a few days:', $count));

        foreach ($this->paymentRequests as $paymentRequest) {
            $message->line(__(':name · :amount · [:bill](:url)', [
                'name' => $paymentRequest->recipient->name,
                'amount' => Number::currency($paymentRequest->outstandingCents() / 100, in: $paymentRequest->currency),
                'bill' => $paymentRequest->bill->title,
                'url' => route('bills.show', $paymentRequest->bill),
            ]));
        }

        return $message
            ->action(__('See your requests'), route('payment-requests.index'))
            ->line(__('Turn these emails off any time in Settings › Notifications.'));
    }
}
