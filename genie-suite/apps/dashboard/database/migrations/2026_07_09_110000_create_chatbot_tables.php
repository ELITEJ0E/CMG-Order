<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatbot_chats', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->nullable();
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->bigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users');
            $table->string('browser_session_id', 255);
            $table->string('status', 16)->default('active');
            $table->json('filters')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();

            $table->index(['tenant_id', 'browser_session_id', 'status']);
            $table->index(['user_id', 'browser_session_id', 'status']);
        });

        Schema::create('chatbot_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('chatbot_chat_id');
            $table->foreign('chatbot_chat_id')->references('id')->on('chatbot_chats');
            $table->string('role', 16);
            $table->text('content');
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });

        Schema::create('chatbot_api_calls', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('chatbot_chat_id');
            $table->foreign('chatbot_chat_id')->references('id')->on('chatbot_chats');
            $table->string('trigger_type', 32)->default('manual');
            $table->json('filters')->nullable();
            $table->integer('status_code')->nullable();
            $table->boolean('success')->default(false);
            $table->string('error_message', 1024)->nullable();
            $table->json('response_payload')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_api_calls');
        Schema::dropIfExists('chatbot_messages');
        Schema::dropIfExists('chatbot_chats');
    }
};
