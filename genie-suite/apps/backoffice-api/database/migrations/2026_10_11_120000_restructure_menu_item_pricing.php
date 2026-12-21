<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pricing restructure:
 *  - Price is now per TIER (menu_item_tier_prices), set in a separate step.
 *  - Sizes are collapsed into modifier groups (a "Size" group with options), so
 *    the dedicated size table + the per-size modifier pivot are removed.
 *  - menu_items.base_price is dropped (pricing lives in tier prices).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_item_tier_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->unsignedInteger('tier');
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_item_id', 'tier']);
            $table->index('menu_item_id');
        });

        // Sizes are now modeled as modifier groups; drop the dedicated tables.
        Schema::dropIfExists('menu_item_size_modifier_group');
        Schema::dropIfExists('menu_item_sizes');

        if (Schema::hasColumn('menu_items', 'base_price')) {
            Schema::table('menu_items', function (Blueprint $table) {
                $table->dropColumn('base_price');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_tier_prices');

        Schema::table('menu_items', function (Blueprint $table) {
            $table->decimal('base_price', 10, 2)->default(0);
        });

        // Recreate the size tables (structure only).
        Schema::create('menu_item_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('price', 10, 2)->default(0);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('menu_item_size_modifier_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_size_id')->constrained('menu_item_sizes')->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained('modifier_groups')->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }
};
