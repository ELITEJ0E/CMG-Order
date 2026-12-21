<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delete Draft (K6c): a draft Campaign is deleted by marking it, as a draft cancelled back from Scheduled keeps the
 * Broadcasts it cancelled, and Broadcasts are never deleted (`broadcasts_guard`). Only a draft is ever deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->timestampTz('deleted_at')->nullable();
        });

        DB::statement("alter table campaigns add constraint campaigns_only_drafts_deleted check (deleted_at is null or status = 'draft')");
    }

    public function down(): void
    {
        DB::statement('alter table campaigns drop constraint campaigns_only_drafts_deleted');

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('deleted_at');
        });
    }
};
