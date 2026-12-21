<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Daily Business Brief, or one of its items, a question was asked
     * with (BriefAttachment::toStored()): a copy, so the question's quote and
     * what a retry sends the AI Engine stay as they were when asked.
     */
    public function up(): void
    {
        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->jsonb('attachment')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->dropColumn('attachment');
        });
    }
};
