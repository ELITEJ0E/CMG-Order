<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each Tenant's Food Cost % (slice 11, D1 and D6): its own estimate of what its food costs as a share of sales
     * before discounts. Campaign Results estimate gross profit from it, in the warehouse, until Genie POS reports
     * each item's cost. No row means it is not set yet.
     */
    public function up(): void
    {
        Schema::create('cost_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained();
            $table->decimal('food_cost_percent', 5, 2);
            $table->foreignId('updated_by')->constrained('users');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_settings');
    }
};
