<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One activity log for every payment request, rather than a table per kind of
 * event. `metadata` carries whatever a given event needs (the method a payer
 * reported, the amount of a payment) without a schema change each time.
 * `ip_address` and `user_agent` are only ever set on events the payer causes
 * on the public page, and are scrubbed after a retention window — see
 * `payup:scrub-payment-request-events`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_request_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_request_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('actor');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['payment_request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_request_events');
    }
};
