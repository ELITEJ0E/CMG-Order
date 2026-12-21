<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Store control: explicitly make a menu item available/unavailable at a specific
 * store. No row for a (item, store) = default (available at stores whose tier
 * matches the item's menu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_item_store_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->boolean('available')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_item_id', 'store_id'], 'menu_item_store_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_store_overrides');
    }
};
