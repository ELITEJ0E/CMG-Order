<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_api_calls', function (Blueprint $table) {
            $table->text('bearer_token')->nullable()->after('request_payload');
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_api_calls', function (Blueprint $table) {
            $table->dropColumn('bearer_token');
        });
    }
};
