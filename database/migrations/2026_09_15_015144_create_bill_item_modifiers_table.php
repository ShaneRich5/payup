<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_item_modifiers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bill_item_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->integer('amount_cents');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_item_modifiers');
    }
};
