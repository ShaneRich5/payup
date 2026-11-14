<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A scanned receipt photo that has not been attached to a bill yet. The scan
 * happens before the bill exists, so the photo waits here, owned by whoever
 * uploaded it, until the bill is saved (the path moves onto
 * `bills.receipt_path` and this row is deleted) or it is pruned after a day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_uploads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_uploads');
    }
};
