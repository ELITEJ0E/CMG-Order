<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment gateway (provider) settings — Portal → Settings → Payment Gateway.
 *
 *   store_id NULL  → the business's default gateway
 *   store_id set   → one store's own gateway; `inherits` = true means the store
 *                    uses the business default (its own details are kept so
 *                    switching back doesn't lose them)
 *
 * `credentials` is encrypted with GENIE_PAYMENTS_KEY (Genie\Shared\Support\CredentialVault)
 * and holds the details per provider: {"fiuu": {...}, "revenue_monster": {...}},
 * so changing provider keeps what was entered for the others.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $table->boolean('inherits')->default(false);
            $table->string('provider', 40)->nullable(); // Genie\Shared\Payments\PaymentProvider value
            $table->string('environment', 20)->default('sandbox'); // sandbox | production
            $table->text('credentials')->nullable(); // encrypted JSON
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_configs');
    }
};
