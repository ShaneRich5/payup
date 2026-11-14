<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A payer saying "I've paid" from the public page. It is a claim, not proof,
 * so it gets its own columns (and the `reported_paid` status) rather than
 * touching `paid_at` — only the owner confirming it makes a request paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->timestamp('reported_paid_at')->nullable()->after('viewed_at');
            $table->string('reported_payment_method')->nullable()->after('reported_paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropColumn(['reported_paid_at', 'reported_payment_method']);
        });
    }
};
