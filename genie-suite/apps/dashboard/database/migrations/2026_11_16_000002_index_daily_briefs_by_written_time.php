<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The latest brief is now the one written last (DailyBrief::latestFor()), not
 * the newest closing date's, so its index follows the written time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_briefs', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'closing_date', 'id']);
            $table->index(['tenant_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('daily_briefs', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'created_at', 'id']);
            $table->index(['tenant_id', 'closing_date', 'id']);
        });
    }
};
