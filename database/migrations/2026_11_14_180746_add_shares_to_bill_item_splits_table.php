<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The weight a split was made with, kept only so the assignment screen can
 * show "2 shares" again. `amount_cents` stays the authoritative money: an even
 * split stores a share of 1 per person, a split by shares stores each weight,
 * and an exact-amount split stores null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_item_splits', function (Blueprint $table) {
            $table->unsignedSmallInteger('shares')->nullable()->after('amount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('bill_item_splits', function (Blueprint $table) {
            $table->dropColumn('shares');
        });
    }
};
