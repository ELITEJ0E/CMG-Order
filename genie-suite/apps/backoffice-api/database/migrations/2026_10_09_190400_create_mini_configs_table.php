<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-business mini program customization.
 *
 * Business owners can only customize a constrained set of things (color theme,
 * logo, selected images) — NOT the layout/design, which comes from the `mini`
 * app's templates. We keep two snapshots:
 *   - draft_settings     : what the owner is editing
 *   - published_settings : what the live mini program reads
 * "Publish" copies draft -> published and stamps published_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mini_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained('businesses')->cascadeOnDelete();

            $table->json('draft_settings')->nullable();
            $table->json('published_settings')->nullable();
            $table->timestamp('published_at')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mini_configs');
    }
};
