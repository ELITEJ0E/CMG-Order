<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Campaign paused or ended mid-send (CDP prototype v1.1, K2e): its messages' queued Deliveries wait while it is
 * paused (`paused_at`) and are skipped once it ends (`cancelled_at`), on every channel, including Members handed on to
 * a later channel afterwards. A batch already going out finishes.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    private const array TABLES = ['sms_messages', 'push_messages', 'whatsapp_messages'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::connection($this->connection)->table($name, function (Blueprint $table) {
                $table->timestampTz('paused_at')->nullable();
                $table->timestampTz('cancelled_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::connection($this->connection)->table($name, fn (Blueprint $table) => $table->dropColumn(['paused_at', 'cancelled_at']));
        }
    }
};
