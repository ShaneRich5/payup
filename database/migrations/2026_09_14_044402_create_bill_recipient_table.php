<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who is splitting a bill, before any item has been assigned to them.
     * The reconstructed model implies this only through bill_item_splits, but a
     * bill needs a guest list while it is still being put together.
     */
    public function up(): void
    {
        Schema::create('bill_recipient', function (Blueprint $table) {
            $table->foreignUlid('bill_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('recipient_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['bill_id', 'recipient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_recipient');
    }
};
