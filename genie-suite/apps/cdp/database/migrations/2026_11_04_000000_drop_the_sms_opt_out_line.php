<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * SMS carry no opt-out line (slice 9b, ADR-033). A scheduled Broadcast's text, frozen at its review with "Reply
     * STOP to opt out" at the end, loses the line, so none goes out promising a STOP that nothing handles. Only the
     * line is cut, so the rest is what staff reviewed, with the brand as it was then. Sent, cancelled and failed
     * Broadcasts keep the text they had, and a sending one can no longer change (`broadcasts_guard`).
     */
    public function up(): void
    {
        DB::update("update broadcasts set text = left(text, -22) where status = 'scheduled' and text like '% Reply STOP to opt out'");
    }

    public function down(): void
    {
        throw new LogicException('The opt-out line cannot be put back: a text may no longer fit one SMS with it.');
    }
};
