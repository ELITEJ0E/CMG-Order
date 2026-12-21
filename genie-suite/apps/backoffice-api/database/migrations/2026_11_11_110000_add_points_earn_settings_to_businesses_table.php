<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rewards settings per business (Portal → Settings → Rewards):
 *   points_earn_rate            points per 1 currency unit spent (default 1)
 *   points_earn_when_redeeming  full | paid | none — Genie\Shared\Rewards\PointsEarnRule
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->decimal('points_earn_rate', 8, 2)->default(1)->after('currency');
            $table->string('points_earn_when_redeeming', 10)->default('full')->after('points_earn_rate');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['points_earn_rate', 'points_earn_when_redeeming']);
        });
    }
};
