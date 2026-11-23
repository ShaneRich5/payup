<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One nudge to a payer about a request: an email Payup sent, or a message the
 * owner copied to send themselves (`manual`). One channel per row, many rows
 * per request over time. `external_id` and `delivered_at` are for a mail
 * provider's message id and delivery webhook once one is set up; `sms` is a
 * future channel. Each reminder also gets a `reminder_sent` activity event.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_request_reminders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_request_id')->constrained()->cascadeOnDelete();
            $table->string('channel');
            $table->string('status');
            $table->string('external_id')->nullable();
            $table->timestamp('sent_at');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['payment_request_id', 'channel', 'sent_at']);
        });

        Schema::table('payment_request_events', function (Blueprint $table) {
            $table->foreignUlid('reminder_id')
                ->nullable()
                ->after('payment_request_id')
                ->constrained('payment_request_reminders')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_request_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reminder_id');
        });

        Schema::dropIfExists('payment_request_reminders');
    }
};
