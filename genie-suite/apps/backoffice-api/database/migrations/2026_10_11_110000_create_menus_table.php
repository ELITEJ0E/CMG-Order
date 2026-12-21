<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A menu belongs to a business and is assigned to one or more numeric store
 * tiers (via menu_tiers). Stores show the menu whose tier matches their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->string('image')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('business_id');
        });

        Schema::create('menu_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->unsignedInteger('tier');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_id', 'tier']);
            $table->index('tier');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_tiers');
        Schema::dropIfExists('menus');
    }
};
