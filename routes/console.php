<?php

use App\Models\ReceiptUpload;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// In production the web container runs these (RUN_SCHEDULER in render.yaml).
// During a deploy the old and new containers overlap, hence onOneServer.

// Receipt photos scanned but never saved with a bill, file included.
Schedule::command('model:prune', ['--model' => [ReceiptUpload::class]])->daily()->onOneServer();

Schedule::command('payup:scrub-payment-request-events')->daily()->onOneServer();

// API tokens past config('sanctum.expiration') are already rejected; this
// deletes their rows a day later.
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily()->onOneServer();
Schedule::command('payup:send-outstanding-request-digests')->weeklyOn(1, '9:00')->onOneServer();
