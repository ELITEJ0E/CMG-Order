<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-store payment channels (Portal → Settings → Payment Channels → store).
 * A store can only switch OFF channels the business allows; a channel without
 * a row follows the business. See PaymentChannel::enabledForStore().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_payment_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('channel', 30); // Genie\Shared\Enums\PaymentChannel value
            $table->boolean('enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['store_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_payment_channels');
    }
};
