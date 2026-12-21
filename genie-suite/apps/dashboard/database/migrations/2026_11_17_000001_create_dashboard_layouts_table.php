<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user's My Dashboard as Customise saved it (card-registry.md, A saved
 * layout): the card ids in order. No row means the standard board.
 *
 * Keyed by the `users` row rather than the Keycloak subject: every operator
 * has one, in local sign-in as in SSO, and a deleted user takes their layout
 * with them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_layouts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->jsonb('cards');
            $table->unsignedSmallInteger('version');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_layouts');
    }
};
