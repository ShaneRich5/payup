<?php

namespace App\Notifications;

use App\Models\PaymentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Number;

/**
 * An email to a payer — who has no account, so this goes to an on-demand
 * route rather than a notifiable model — nudging them about what they still
 * owe, with their pay link.
 */
class PaymentReminder extends Notification
{
    use Queueable;

    public function __construct(public PaymentRequest $paymentRequest)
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
        $paymentRequest = $this->paymentRequest;
        $amount = Number::currency($paymentRequest->outstandingCents() / 100, in: $paymentRequest->currency);

        return (new MailMessage)
            ->subject(__(':owner is asking for :amount', ['owner' => $paymentRequest->owner->name, 'amount' => $amount]))
            ->greeting(__('Hi :name,', ['name' => $paymentRequest->recipient->name]))
            ->line(__('A quick reminder from :owner about :amount for :bill.', [
                'owner' => $paymentRequest->owner->name,
                'amount' => $amount,
                'bill' => $paymentRequest->bill->title,
            ]))
            ->action(__('See how to pay'), route('payment-requests.show', $paymentRequest->token))
            ->line(__('Payup never touches your money — you pay in the app you already use.'));
    }
}
