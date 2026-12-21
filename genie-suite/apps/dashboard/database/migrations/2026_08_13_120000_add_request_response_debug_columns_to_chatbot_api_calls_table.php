<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_api_calls', function (Blueprint $table) {
            $table->json('request_payload')->nullable()->after('filters');
            $table->text('response_body')->nullable()->after('response_payload');
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_api_calls', function (Blueprint $table) {
            $table->dropColumn(['request_payload', 'response_body']);
        });
    }
};
