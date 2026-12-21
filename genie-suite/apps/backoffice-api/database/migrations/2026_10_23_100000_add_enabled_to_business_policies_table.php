<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-policy on/off switch: whether the policy is listed in the mini program's
 * Settings page (and reachable at its policy URL). Defaults to on, so existing
 * policies keep showing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_policies', function (Blueprint $table) {
            $table->boolean('enabled')->default(true)->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('business_policies', function (Blueprint $table) {
            $table->dropColumn('enabled');
        });
    }
};
