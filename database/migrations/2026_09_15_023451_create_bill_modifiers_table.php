<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A calculation instruction that applies to the whole bill rather than to
     * one item — a promo discount, a delivery fee, a large-party gratuity.
     *
     * `value` is the number as entered (a dollar amount for `fixed`, a rate for
     * `percentage`); `amount_cents` is the signed money it resolved to, stored
     * so nothing downstream has to re-evaluate a percentage.
     */
    public function up(): void
    {
        Schema::create('bill_modifiers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bill_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('calculation_type')->default('fixed');
            $table->string('operation')->default('add');
            $table->string('stage_applied_to')->default('pre_total');
            $table->decimal('value', 10, 4);
            $table->integer('amount_cents')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['bill_id', 'stage_applied_to', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_modifiers');
    }
};
