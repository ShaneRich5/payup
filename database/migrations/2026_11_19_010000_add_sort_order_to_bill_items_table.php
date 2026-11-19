<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order the owner entered a bill's items in, mirroring
 * `bill_modifiers.sort_order`. Editing a bill updates items in place, so an
 * item inserted between two others is newer than both; ordering by id alone
 * would drop it to the end. Existing rows keep 0 and fall back to id order,
 * which is the order they were created in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_items', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('total_cents');
        });
    }

    public function down(): void
    {
        Schema::table('bill_items', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
