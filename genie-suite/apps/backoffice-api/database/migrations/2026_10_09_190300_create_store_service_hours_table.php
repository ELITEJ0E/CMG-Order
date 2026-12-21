<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Open/close times per store, per service type, per day of week (incl. a
 * `public_holiday` pseudo-day). One row = one (store, service_type, day).
 *
 * `closed` marks a day the service does not operate. Times are stored as HH:MM.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_service_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('service_type');     // ServiceType value
            $table->string('day_of_week');       // DayOfWeek value (incl public_holiday)
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('closed')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['store_id', 'service_type', 'day_of_week'], 'store_service_hours_unique');
            $table->index('store_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_service_hours');
    }
};
