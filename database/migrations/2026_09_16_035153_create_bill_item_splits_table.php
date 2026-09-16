<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_item_splits', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bill_item_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('recipient_id')->constrained()->cascadeOnDelete();
            $table->integer('amount_cents');
            $table->timestamps();

            $table->unique(['bill_item_id', 'recipient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_item_splits');
    }
};
