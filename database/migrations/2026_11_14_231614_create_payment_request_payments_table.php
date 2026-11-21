<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money the owner has recorded as received against a request — one row per
 * payment, so "$20 now, the rest on Friday" keeps its history. The request's
 * frozen `amount_cents` never changes; its status follows the sum of these.
 * Bookkeeping only: Payup still never moves money.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_request_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_request_id')->constrained()->cascadeOnDelete();
            $table->integer('amount_cents');
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_request_payments');
    }
};
