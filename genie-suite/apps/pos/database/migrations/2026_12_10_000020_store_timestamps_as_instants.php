<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The columns made `timestamptz(0)` before B16: each keeps milliseconds from now on. */
    private const COLUMNS = [
        'areas' => ['created_at', 'updated_at'],
        'business_days' => ['created_at', 'updated_at'],
        'categories' => ['created_at', 'updated_at'],
        'cdp_outbox' => ['created_at', 'delivered_at', 'give_up_at', 'next_attempt_at', 'occurred_at', 'updated_at'],
        'clock_entries' => ['created_at', 'updated_at'],
        'counters' => ['created_at', 'updated_at'],
        'device_pairings' => ['created_at', 'expires_at', 'used_at'],
        'devices' => ['last_seen_at', 'paired_at', 'revoked_at'],
        'discounts' => ['created_at', 'updated_at'],
        'drawer_sessions' => ['created_at', 'updated_at'],
        'einvoice_counters' => ['created_at', 'updated_at'],
        'einvoice_outbox' => ['created_at', 'delivered_at', 'give_up_at', 'next_attempt_at', 'updated_at'],
        'idempotency_keys' => ['completed_at', 'created_at'],
        'item_availability' => ['updated_at'],
        'items' => ['created_at', 'updated_at'],
        'member_captures' => ['captured_at', 'created_at', 'updated_at'],
        'modifier_groups' => ['created_at', 'updated_at'],
        'modifier_options' => ['created_at', 'updated_at'],
        'order_flags' => ['created_at'],
        'orders' => ['created_at', 'updated_at'],
        'outlet_settings' => ['created_at', 'updated_at'],
        'outlets' => ['created_at', 'updated_at'],
        'reasons' => ['created_at', 'updated_at'],
        'receipt_emails' => ['created_at', 'failed_at', 'sent_at', 'updated_at'],
        'staff' => ['created_at', 'pin_changed_at', 'pin_locked_until', 'updated_at'],
        'suppliers' => ['created_at', 'updated_at'],
        'tables' => ['created_at', 'updated_at'],
        'tax_invoices' => ['created_at', 'updated_at'],
        'tender_option_outlets' => ['updated_at'],
        'tender_options' => ['created_at', 'updated_at'],
        'training_sessions' => ['created_at', 'updated_at'],
    ];

    /** Each record's columns written from a device's time, by its document's key of the same name. */
    private const DOCUMENT_COLUMNS = [
        'orders' => ['opened_at', 'held_at', 'closed_at', 'seated_at', 'bill_printed_at', 'changed_at'],
        'business_days' => ['opened_at', 'closed_at', 'changed_at'],
        'drawer_sessions' => ['opened_at', 'counted_at', 'changed_at'],
        'clock_entries' => ['clocked_in_at', 'clocked_out_at', 'changed_at'],
        'training_sessions' => ['started_at', 'ended_at', 'changed_at'],
    ];

    /**
     * Every stored time is the instant, to the millisecond (B16).
     *
     * Before B16 Laravel wrote each time as its wall clock with no offset and no fraction, which Postgres read as UTC:
     * a device's time (`12:31:05.120+08:00`) was stored 8 hours late and without its milliseconds. The pgsql grammar
     * now writes `Y-m-d H:i:s.vP` (App\Database\PosPostgresGrammar). This widens every `timestamptz(0)` column to
     * `(3)`, then corrects the rows from their source of truth, not by shifting them 8 hours, since a column was wrong
     * only when the command being saved set it: each record's document (UTC, with milliseconds), and each command's
     * envelope (its `occurred_at` as sent). Each update touches only a row whose value differs, and a document without
     * a key (`seated_at` before B9) leaves its column alone, so running it twice changes nothing. Times the server
     * took (`now()`) were right to the second; their lost milliseconds can't be recovered and are left.
     */
    public function up(): void
    {
        $this->setPrecision(3);

        foreach (self::DOCUMENT_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $this->fromDocument($table, $column);
            }
        }

        // Rows kept in their order's or drawer's document.
        DB::update(<<<'SQL'
            UPDATE payments p SET taken_at = (e->>'taken_at')::timestamptz
            FROM orders o, jsonb_array_elements(o.document->'payments') e
            WHERE o.id = p.order_id AND o.tenant_id = p.tenant_id AND jsonb_typeof(o.document->'payments') = 'array'
              AND lower(e->>'id') = p.id::text AND e->'taken_at' IS NOT NULL
              AND p.taken_at IS DISTINCT FROM (e->>'taken_at')::timestamptz
            SQL);
        DB::update(<<<'SQL'
            UPDATE refunds r SET refunded_at = (e->>'refunded_at')::timestamptz
            FROM orders o, jsonb_array_elements(o.document->'refunds') e
            WHERE o.id = r.order_id AND o.tenant_id = r.tenant_id AND jsonb_typeof(o.document->'refunds') = 'array'
              AND lower(e->>'id') = r.id::text AND e->'refunded_at' IS NOT NULL
              AND r.refunded_at IS DISTINCT FROM (e->>'refunded_at')::timestamptz
            SQL);
        DB::update(<<<'SQL'
            UPDATE drawer_movements m SET occurred_at = (d.document->'movements'->m.position->>'occurred_at')::timestamptz
            FROM drawer_sessions d
            WHERE d.id = m.drawer_session_id AND d.tenant_id = m.tenant_id
              AND d.document->'movements'->m.position->'occurred_at' IS NOT NULL
              AND m.occurred_at IS DISTINCT FROM (d.document->'movements'->m.position->>'occurred_at')::timestamptz
            SQL);

        // From the command envelopes, as sent with their offset, truncated to the millisecond as Time and the grammar
        // do. A null occurred_at is a malformed envelope: it is left, and its string never cast.
        DB::update(<<<'SQL'
            UPDATE commands SET occurred_at = date_trunc('milliseconds', (envelope->>'occurred_at')::timestamptz)
            WHERE occurred_at IS NOT NULL
              AND occurred_at IS DISTINCT FROM CASE WHEN occurred_at IS NOT NULL
                  THEN date_trunc('milliseconds', (envelope->>'occurred_at')::timestamptz) END
            SQL);
        DB::update(<<<'SQL'
            UPDATE member_captures mc SET captured_at = c.occurred_at
            FROM commands c
            WHERE c.id = mc.command_id AND c.tenant_id = mc.tenant_id AND c.occurred_at IS NOT NULL
              AND mc.captured_at IS DISTINCT FROM c.occurred_at
            SQL);
        // An OrderCompleted took the time of the command that made its version; a row with no such command (a merge
        // names the other order) is left.
        DB::update(<<<'SQL'
            UPDATE cdp_outbox x SET occurred_at = c.occurred_at
            FROM commands c
            WHERE x.event_type = 'OrderCompleted' AND c.tenant_id = x.tenant_id AND c.order_id = x.order_id
              AND c.order_revision = x.order_version AND c.status = 'accepted' AND c.occurred_at IS NOT NULL
              AND x.occurred_at IS DISTINCT FROM c.occurred_at
            SQL);
        DB::update(<<<'SQL'
            UPDATE cdp_outbox x SET occurred_at = (e->>'refunded_at')::timestamptz
            FROM orders o, jsonb_array_elements(o.document->'refunds') e
            WHERE x.event_type = 'OrderRefunded' AND o.id = x.order_id AND o.tenant_id = x.tenant_id
              AND jsonb_typeof(o.document->'refunds') = 'array' AND lower(e->>'id') = x.refund_id::text
              AND e->'refunded_at' IS NOT NULL AND x.occurred_at IS DISTINCT FROM (e->>'refunded_at')::timestamptz
            SQL);
    }

    /**
     * Narrows the columns back to whole seconds. The corrections stay: the old values were wrong, and the code
     * before B16 reads these columns only to sort, filter and display.
     */
    public function down(): void
    {
        $this->setPrecision(0);
    }

    private function setPrecision(int $precision): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            DB::statement(sprintf('ALTER TABLE %s %s', $table, implode(', ', array_map(
                fn (string $column) => "ALTER COLUMN {$column} TYPE timestamptz({$precision})",
                $columns,
            ))));
        }
    }

    /** A record's column from its document's key, where the document has the key and the two differ. */
    private function fromDocument(string $table, string $column, ?string $key = null): void
    {
        $key ??= $column;

        DB::update(<<<SQL
            UPDATE {$table} SET {$column} = (document->>'{$key}')::timestamptz
            WHERE document->'{$key}' IS NOT NULL AND {$column} IS DISTINCT FROM (document->>'{$key}')::timestamptz
            SQL);
    }
};
