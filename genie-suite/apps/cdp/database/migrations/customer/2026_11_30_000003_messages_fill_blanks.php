<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Broadcast's SMS and push (CDP prototype v1.1, K2c) fill each Member's blanks, such as {{first_name}}, as a WhatsApp
 * does, and its SMS has a second text for Members without the Mobile App when its offer is a Voucher they could not
 * open.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('sms_messages', function (Blueprint $table) {
            // `RM0` and the brand first, as `text`; for Members with no active Push Device.
            $table->text('no_app_text')->nullable();
            // What fills each blank: {first_name: {source: "first_name", fallback: "there"}, ...}.
            $table->jsonb('fills')->nullable();
            // The Offer Issue whose Voucher the voucher blanks name.
            $table->unsignedBigInteger('offer_issue_id')->nullable();
        });

        Schema::connection($this->connection)->table('push_messages', function (Blueprint $table) {
            $table->jsonb('fills')->nullable();
            $table->unsignedBigInteger('offer_issue_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('push_messages', function (Blueprint $table) {
            $table->dropColumn(['fills', 'offer_issue_id']);
        });
        Schema::connection($this->connection)->table('sms_messages', function (Blueprint $table) {
            $table->dropColumn(['no_app_text', 'fills', 'offer_issue_id']);
        });
    }
};
