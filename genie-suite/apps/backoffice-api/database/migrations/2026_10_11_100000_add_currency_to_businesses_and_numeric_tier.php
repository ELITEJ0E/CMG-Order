<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Currency moves to the BUSINESS (default MYR); stores inherit it. Store `tier`
 * becomes numeric (integer tier level) instead of free text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('currency', 3)->default('MYR')->after('status');
        });

        // Backfill business currency from an existing store currency if present,
        // otherwise MYR.
        foreach (DB::table('businesses')->get() as $business) {
            $storeCurrency = DB::table('stores')
                ->where('business_id', $business->id)
                ->whereNotNull('currency')
                ->value('currency');

            DB::table('businesses')->where('id', $business->id)->update([
                'currency' => $storeCurrency ?: 'MYR',
            ]);
        }

        // Store tier -> integer (nullable). Existing non-numeric values become null.
        Schema::table('stores', function (Blueprint $table) {
            $table->unsignedInteger('tier')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->string('tier')->nullable()->change();
        });
    }
};
