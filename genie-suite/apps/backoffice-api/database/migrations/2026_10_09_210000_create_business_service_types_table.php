<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service types a BUSINESS supports (business-level config). A store may only
 * enable service types that are in its business's set — this is the allowed
 * universe that store selection is constrained to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_service_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('service_type'); // Genie\Shared\Enums\ServiceType value
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['business_id', 'service_type']);
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_service_types');
    }
};
