<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Compare's figures (slice 12, D13), recorded with each run over the 91 days to its as-of date, so they always
     * describe the version and the Members the run recorded. Null on the runs from before them.
     */
    public function up(): void
    {
        Schema::table('segment_runs', function (Blueprint $table) {
            // The matching Members' Visits and the amount they paid (sen).
            $table->unsignedInteger('visits')->nullable();
            $table->bigInteger('collected')->nullable();
            // How many of them visited.
            $table->unsignedInteger('visiting_members')->nullable();
            // Their Visits by Day Part, {"lunch": 12, …}, with no key for a Day Part without any.
            $table->jsonb('day_part_visits')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('segment_runs', function (Blueprint $table) {
            $table->dropColumn(['visits', 'collected', 'visiting_members', 'day_part_visits']);
        });
    }
};
