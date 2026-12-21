<?php

use App\Messaging\OptOutLink;
use App\Messaging\SmsText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Every marketing SMS ends with the Member's opt-out link (slice 9d, ADR-037), so staff's text has the link's
     * length less room than when it was written. Nothing is cut: a scheduled Broadcast that no longer fits is refused
     * when it is due, as one whose brand grew is (D10), and a template is refused when it is next used or saved. This
     * lists both, so staff can be told before. Automations use templates, so they are covered by the templates.
     */
    public function up(): void
    {
        // The rule as it was then, kept here: `RM0 ` and the body, in one part with the link. K2c changed the rule since.
        $tooLong = fn (string $text): bool => SmsText::of($text)->length + OptOutLink::length() > SmsText::of($text)->perPart();
        $compose = fn (string $body, string $brand): string => 'RM0 '.trim(str_replace('{brand}', $brand, str_replace(["\r\n", "\r"], "\n", $body)));
        $brands = DB::table('tenants')->pluck('name', 'id');

        $broadcasts = DB::table('broadcasts')->where('status', 'scheduled')->whereNotNull('text')->get(['id', 'tenant_id', 'text'])
            ->filter(fn (object $row): bool => $tooLong($row->text));
        $templates = DB::table('sms_templates')->whereNull('archived_at')->get(['id', 'tenant_id', 'body'])
            ->filter(fn (object $row): bool => $tooLong($compose($row->body, (string) ($brands[$row->tenant_id] ?? ''))));

        if ($broadcasts->isNotEmpty() || $templates->isNotEmpty()) {
            echo '  With the '.OptOutLink::length().'-character opt-out link, these no longer fit one SMS:'
                .' scheduled Broadcasts '.($broadcasts->isEmpty() ? 'none' : $broadcasts->map(fn (object $row): string => "{$row->id} (Tenant {$row->tenant_id})")->implode(', '))
                .'; SMS templates '.($templates->isEmpty() ? 'none' : $templates->map(fn (object $row): string => "{$row->id} (Tenant {$row->tenant_id})")->implode(', '))
                .'.'.PHP_EOL;
        }
    }

    public function down(): void
    {
        // Nothing was changed.
    }
};
