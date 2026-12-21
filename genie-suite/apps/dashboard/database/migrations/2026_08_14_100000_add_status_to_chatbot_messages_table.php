<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->string('status', 16)->default('complete')->after('role');
            $table->string('error_message', 1024)->nullable()->after('content');

            $table->index(['chatbot_chat_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->dropIndex(['chatbot_chat_id', 'status']);
            $table->dropColumn(['status', 'error_message']);
        });
    }
};
