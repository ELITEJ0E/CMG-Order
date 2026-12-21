<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Tenant a business is in Genie's CDP (the CDP's own bigint ID), set by Genie
 * staff with `php artisan business:link-tenant`. Null: the business is not on the
 * CDP (no customer sign-in, no points). One Tenant is one business, so it is
 * unique when set; a soft-deleted business keeps its link until it is moved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable()->unique()->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropUnique(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};
