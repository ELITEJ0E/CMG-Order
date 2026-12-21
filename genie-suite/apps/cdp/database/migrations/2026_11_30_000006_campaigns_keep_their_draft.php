<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A draft Campaign's plan as the builder left it (CDP prototype v1.1, K5): Save as Draft keeps every step's choices,
     * including those a launched Campaign keeps on its Broadcast (the Segment, the channels and their text, the time),
     * until it is launched, when the plan becomes the Campaign and its first send. The plan is kept: a Campaign whose
     * first send fails is a draft again, and opens in the builder as it was launched.
     */
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->jsonb('draft')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn('draft');
        });
    }
};
