<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * All Segments' Main Order Channels (CDP prototype v1.1 `all-segments.html`): each run's Visits by order channel
     * over the 91 days to its as-of date, beside its Visits by Day Part. Null on the runs from before it.
     */
    public function up(): void
    {
        Schema::table('segment_runs', function (Blueprint $table) {
            // {"pos": 40, "app": 12, …}, with no key for a channel without any Visit.
            $table->jsonb('channel_visits')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('segment_runs', function (Blueprint $table) {
            $table->dropColumn('channel_visits');
        });
    }
};
