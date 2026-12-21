<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Beely's structured answer (AskAnswerData), kept with its reply so the
     * card, its links and its follow-up draw again on every load.
     */
    public function up(): void
    {
        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->jsonb('answer')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->dropColumn('answer');
        });
    }
};
