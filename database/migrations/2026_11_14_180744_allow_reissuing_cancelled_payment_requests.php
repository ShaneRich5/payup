<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A recipient used to get exactly one request per bill, ever, so a cancelled
 * request was a dead end. Now only a live (non-cancelled) request is unique
 * per (bill, recipient): cancelling frees the pair for a reissue while the
 * cancelled row stays as history.
 *
 * The partial index is raw SQL because the schema builder can't express a
 * `WHERE` on an index. Postgres (production) and SQLite (tests) both support
 * it; MySQL does not, and isn't a target.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            // Keeps an index covering the bill_id foreign key once the unique one goes.
            $table->index(['bill_id', 'recipient_id']);
            $table->dropUnique(['bill_id', 'recipient_id']);
        });

        DB::statement(
            "create unique index payment_requests_active_recipient_unique on payment_requests (bill_id, recipient_id) where status <> 'cancelled'"
        );
    }

    public function down(): void
    {
        DB::statement('drop index payment_requests_active_recipient_unique');

        Schema::table('payment_requests', function (Blueprint $table) {
            $table->unique(['bill_id', 'recipient_id']);
            $table->dropIndex(['bill_id', 'recipient_id']);
        });
    }
};
