<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            // Configurable, business-defined identifier (NOT the auto-increment id).
            // Declared right after id() by column order; `after()` is not valid
            // inside a Schema::create (only in ALTER/Schema::table).
            $table->string('store_id');
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();

            $table->string('code');
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone_no')->nullable();

            $table->decimal('longitude', 11, 7)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();

            $table->string('image')->nullable();
            $table->string('tier')->nullable();

            $table->boolean('status')->default(true);          // active/inactive
            $table->boolean('receive_order')->default(true);

            // Taxes: applicability flags + rates.
            $table->boolean('tax_1_applicable')->default(false);
            $table->boolean('tax_2_applicable')->default(false);
            $table->boolean('tax_3_applicable')->default(false);
            $table->decimal('tax_1', 8, 4)->default(0);
            $table->decimal('tax_2', 8, 4)->default(0);
            $table->decimal('tax_3', 8, 4)->default(0);

            $table->string('currency', 3)->default('USD');

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // store_id and code are each unique per business (not globally).
            $table->unique(['business_id', 'store_id']);
            $table->unique(['business_id', 'code']);
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
