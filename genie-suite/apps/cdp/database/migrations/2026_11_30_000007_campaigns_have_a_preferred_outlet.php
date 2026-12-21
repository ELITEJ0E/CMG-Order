<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Campaign's Preferred Outlet (K5, the builder's Who step): the outlets its Members order from most, as the Member
 * facts' outlet IDs. Null for All Outlets; the outlet goal uses its own outlet instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->jsonb('outlets')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('outlets');
        });
    }
};
