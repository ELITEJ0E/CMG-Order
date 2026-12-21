<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

// Genie Insights (the column, the Insights log and the insight pages) are dropped; Today's Brief and
// Notifications replace them. Their tables go with them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('insight_details');
        Schema::dropIfExists('insights');
        Schema::dropIfExists('insight_api_calls');
    }
};
