<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `store_id` is a CONFIGURABLE business-defined identifier for the store — NOT
 * the auto-increment primary key `id`. Placed right after `id`, unique per
 * business.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: a fresh install already gets store_id from the create
        // migration. This only applies to databases created before that change.
        if (Schema::hasColumn('stores', 'store_id')) {
            return;
        }

        Schema::table('stores', function (Blueprint $table) {
            $table->string('store_id')->after('id');
            $table->unique(['business_id', 'store_id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('stores', 'store_id')) {
            return;
        }

        Schema::table('stores', function (Blueprint $table) {
            $table->dropUnique(['business_id', 'store_id']);
            $table->dropColumn('store_id');
        });
    }
};
