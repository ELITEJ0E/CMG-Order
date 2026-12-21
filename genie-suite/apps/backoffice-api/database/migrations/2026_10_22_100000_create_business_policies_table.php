<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business policy pages (Terms of Service, Privacy, Refund, Shipping/Delivery).
 *
 * Each policy is EITHER written in the portal's HTML editor (`content`, stored
 * sanitized) OR points to the business's own web page (`url`). `mode` records
 * which one the owner picked; both fields are kept so switching back and forth
 * doesn't lose work.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('type', 50); // Genie\Shared\Enums\PolicyType value
            $table->string('mode', 10)->default('content'); // content | url
            $table->longText('content')->nullable(); // sanitized HTML
            $table->string('url', 2048)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['business_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_policies');
    }
};
