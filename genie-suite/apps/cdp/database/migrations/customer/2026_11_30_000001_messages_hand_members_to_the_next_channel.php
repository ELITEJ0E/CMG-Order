<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One message per Member, on the first channel that reaches them (ADR-046, CDP prototype v1.1 K2):
 *
 * - each Tenant's channel order, a Messaging Rule: *reach* (WhatsApp, SMS, push) until it chooses another;
 * - each channel's message of a send names the channel its unreachable Members are handed to next. A push that fell
 *   back to the send's SMS (slice 9c, D11) is the chain push then SMS.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);

        $schema->table('messaging_rules', function (Blueprint $table) {
            $table->jsonb('channel_order')->default(DB::raw("'[\"whatsapp\", \"sms\", \"push\"]'::jsonb"));
        });

        foreach (['sms_messages', 'push_messages'] as $name) {
            $schema->table($name, function (Blueprint $table) {
                $table->string('next_channel', 10)->nullable();
            });
        }

        DB::connection($this->connection)->statement(<<<'SQL'
            update push_messages set next_channel = 'sms'
            where broadcast_id is not null
              and exists (select 1 from sms_messages where sms_messages.broadcast_id = push_messages.broadcast_id)
            SQL);
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);

        foreach (['sms_messages', 'push_messages'] as $name) {
            $schema->table($name, function (Blueprint $table) {
                $table->dropColumn('next_channel');
            });
        }

        $schema->table('messaging_rules', function (Blueprint $table) {
            $table->dropColumn('channel_order');
        });
    }
};
