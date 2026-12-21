<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An order's lines, as priced: the menu item, its name and chosen options' names
 * then, and the unit price (the tier price plus the options') and net in sen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('menu_items');
            $table->string('title');
            $table->json('options');
            $table->unsignedSmallInteger('qty');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('net');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_lines');
    }
};
