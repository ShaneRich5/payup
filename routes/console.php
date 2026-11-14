<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('payup:scrub-payment-request-events')->daily();
Schedule::command('payup:send-outstanding-request-digests')->weeklyOn(1, '9:00');
