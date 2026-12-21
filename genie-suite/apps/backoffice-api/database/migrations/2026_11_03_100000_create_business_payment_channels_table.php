<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment channels a business allows at mini program checkout
 * (Portal → Settings → Payment Channels). One row per channel the owner has
 * saved; a channel without a row uses PaymentChannel::defaultEnabled().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_payment_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('channel', 30); // Genie\Shared\Enums\PaymentChannel value
            $table->boolean('enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_payment_channels');
    }
};
