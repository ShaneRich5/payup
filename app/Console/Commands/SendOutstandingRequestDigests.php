<?php

namespace App\Console\Commands;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Notifications\OutstandingRequestsDigest;
use App\PaymentRequestStatus;
use DateTimeInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

#[Signature('payup:send-outstanding-request-digests {--days=3 : Only include requests sent at least this many days ago}')]
#[Description('Email each organizer a list of their requests that are still unpaid')]
class SendOutstandingRequestDigests extends Command
{
    /**
     * One email per organizer who hasn't opted out and has something that's
     * been waiting. Nobody with nothing outstanding hears from us.
     */
    public function handle(): int
    {
        $sentBefore = now()->subDays((int) $this->option('days'));
        $sent = 0;

        User::query()
            ->where('wants_request_digest', true)
            ->whereHas('paymentRequests', function (Builder $query) use ($sentBefore): void {
                $this->waiting($query, $sentBefore);
            })
            ->chunkById(100, function (Collection $users) use ($sentBefore, &$sent): void {
                foreach ($users as $user) {
                    $waiting = $this->waiting(PaymentRequest::query()->whereBelongsTo($user, 'owner'), $sentBefore)
                        ->with('bill', 'recipient', 'payments')
                        ->oldest('sent_at')
                        ->get();

                    $user->notify(new OutstandingRequestsDigest($waiting));
                    $sent++;
                }
            });

        $this->info("Sent {$sent} digests.");

        return self::SUCCESS;
    }

    /**
     * Requests still owed money that went out before the cutoff.
     *
     * @param  Builder<PaymentRequest>  $query
     * @return Builder<PaymentRequest>
     */
    private function waiting(Builder $query, DateTimeInterface $sentBefore): Builder
    {
        return $query
            ->whereIn('status', PaymentRequestStatus::outstanding())
            ->where('sent_at', '<=', $sentBefore);
    }
}
