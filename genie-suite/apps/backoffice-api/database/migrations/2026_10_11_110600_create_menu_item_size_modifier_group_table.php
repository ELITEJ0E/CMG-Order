<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-size modifier groups: links a size to the modifier groups it offers, so
 * "different size may have different modifiers". When an item has NO sizes, its
 * modifier groups apply to the whole item (no pivot rows needed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_item_size_modifier_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_size_id')->constrained('menu_item_sizes')->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained('modifier_groups')->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_item_size_id', 'modifier_group_id'], 'size_modifier_group_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_size_modifier_group');
    }
};
