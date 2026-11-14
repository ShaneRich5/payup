<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's own entry in their address book, so they can take a share of a
 * bill like anyone else. At most one per owner, enforced by a partial unique
 * index (raw SQL for the `WHERE`; supported by Postgres and SQLite).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->boolean('is_self')->default(false)->after('owner_id');
        });

        DB::statement(
            'create unique index recipients_one_self_per_owner on recipients (owner_id) where is_self = true'
        );
    }

    public function down(): void
    {
        DB::statement('drop index recipients_one_self_per_owner');

        Schema::table('recipients', function (Blueprint $table) {
            $table->dropColumn('is_self');
        });
    }
};
