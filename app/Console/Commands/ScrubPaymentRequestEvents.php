<?php

namespace App\Console\Commands;

use App\Models\PaymentRequestEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payup:scrub-payment-request-events {--days=90 : Keep payer IP addresses and user agents this many days}')]
#[Description('Clear payer IP addresses and user agents from activity-log entries past the retention window')]
class ScrubPaymentRequestEvents extends Command
{
    /**
     * The log entry itself stays — only the identifying details of whoever
     * opened a public link are dropped once they're no longer useful.
     */
    public function handle(): int
    {
        $cutoff = now()->subDays((int) $this->option('days'));

        $scrubbed = PaymentRequestEvent::query()
            ->where('created_at', '<', $cutoff)
            ->where(fn ($query) => $query->whereNotNull('ip_address')->orWhereNotNull('user_agent'))
            ->update(['ip_address' => null, 'user_agent' => null]);

        $this->info("Scrubbed {$scrubbed} activity-log entries.");

        return self::SUCCESS;
    }
}
