<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service types a store offers (pick_up, dine_in, takeaway, ...). A store may
 * enable several; hours are defined per type per day in store_service_hours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_service_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('service_type');            // Genie\Shared\Enums\ServiceType value
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['store_id', 'service_type']);
            $table->index('store_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_service_types');
    }
};
