<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where Members earn and spend points (CDP HITL 37, group C5): earning on spend can be turned off on its own, and
 * kept to some order channels; spending as money off can be kept to the mini program or the app, and to a share of
 * the order; claiming vouchers with points can be turned off. Every version so far earned on every channel, let
 * points pay all of what was due, wherever they could be spent, and sold Rewards, so that is what the columns
 * default to. Adding the columns writes no row, so the versions' trigger, which refuses any change, is not in the way.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('loyalty_programme_versions', function (Blueprint $table) {
            $table->boolean('earn_on')->default(true);
            $table->jsonb('earn_channels')->default('["pos", "mini_program", "app"]');
            $table->jsonb('spend_channels')->default('["mini_program", "app"]');
            $table->unsignedSmallInteger('spend_max_share')->default(100);
            $table->boolean('points_to_voucher')->default(true);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('loyalty_programme_versions', function (Blueprint $table) {
            $table->dropColumn(['earn_on', 'earn_channels', 'spend_channels', 'spend_max_share', 'points_to_voucher']);
        });
    }
};
