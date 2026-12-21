<?php

use App\Broadcasting\BroadcastText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automations on the CDP prototype v1.1's eight triggers (K8a): one Automation a trigger per Tenant, with a timing, a
 * Send At time, a Preferred Outlet, and a Campaign send's message columns in place of the midfi channel and SMS
 * template; a run keeps that message as it ran. An Automation goes out when its timing falls due rather than reading
 * Moments by a cursor, and each firing records whether it fired or why it was skipped, and its occasion (a birthday's
 * year, a tier), which it fires for once. Each Automation and run so far is migrated as it was: the midfi triggers
 * become the nearest timing, and an SMS template becomes the text it sent.
 */
return new class extends Migration
{
    /** The midfi triggers, as the new trigger and timing. */
    private const array TRIGGERS = [
        'joined' => ['welcome', 'right_away', null],
        // First Visit fired the day of the first order; First Order's nearest timing is 1 day after it.
        'first_visit' => ['first_order', 'days_after', 1],
        'birthday' => ['birthday', 'on_the_day', null],
        'birthday_month' => ['birthday', 'month_start', null],
        'lapsed' => ['lapsed', 'right_away', null],
    ];

    /** The midfi channel names, as the channels a message may use (ADR-046). */
    private const array CHANNELS = ['sms' => ['sms'], 'push' => ['push'], 'push_or_sms' => ['push', 'sms']];

    public function up(): void
    {
        Schema::table('automations', function (Blueprint $table) {
            $table->string('timing', 15)->nullable();
            // Days, or near tier's %.
            $table->unsignedSmallInteger('timing_value')->nullable();
            // `HH:MM` Malaysia time for a timing in days; null for the trigger's own time.
            $table->string('send_at', 5)->nullable();
            // Its Preferred Outlet; null for All Outlets.
            $table->jsonb('outlets')->nullable();
            // Its message, as a Campaign send's (CampaignBuilder::send).
            $table->jsonb('channels')->nullable();
            $table->string('body', 500)->nullable();
            $table->string('text', 500)->nullable();
            $table->string('encoding', 10)->nullable();
            $table->text('no_app_body')->nullable();
            $table->text('no_app_text')->nullable();
            $table->foreignId('whatsapp_template_id')->nullable()->constrained();
            $table->foreignId('whatsapp_template_version_id')->nullable()->constrained();
            $table->jsonb('fills')->nullable();
            // The builder's choices as it left them, for it to reopen (K8b).
            $table->jsonb('plan')->nullable();
        });

        Schema::table('automation_runs', function (Blueprint $table) {
            // The Automation's message columns when it ran; null when only the offer went out.
            $table->jsonb('message')->nullable();
            // Moments that no longer held when they fell due, and of Members not of its Preferred Outlets.
            $table->unsignedInteger('changed')->default(0);
            $table->unsignedInteger('other_outlet')->default(0);
        });

        $automations = DB::table('automations')
            ->join('tenants', 'tenants.id', '=', 'automations.tenant_id')
            ->leftJoin('sms_templates', 'sms_templates.id', '=', 'automations.sms_template_id')
            ->orderBy('automations.id')
            ->get(['automations.*', 'sms_templates.body as template_body', 'tenants.name as tenant_name']);

        foreach ($automations as $automation) {
            [$trigger, $timing, $value] = self::TRIGGERS[$automation->trigger];

            DB::table('automations')->where('id', $automation->id)->update([
                'trigger' => $trigger,
                'timing' => $timing,
                'timing_value' => $value,
                ...self::message($automation),
            ]);
        }

        $runs = DB::table('automation_runs')
            ->join('tenants', 'tenants.id', '=', 'automation_runs.tenant_id')
            ->leftJoin('sms_templates', 'sms_templates.id', '=', 'automation_runs.sms_template_id')
            ->whereNotNull('automation_runs.channel')
            ->orderBy('automation_runs.id')
            ->get(['automation_runs.*', 'sms_templates.body as template_body', 'tenants.name as tenant_name']);

        foreach ($runs as $run) {
            $message = self::message($run);

            DB::table('automation_runs')->where('id', $run->id)->update(['message' => $message['channels'] === null ? null : json_encode([
                ...$message,
                'channels' => json_decode($message['channels']),
                'no_app_body' => null,
                'no_app_text' => null,
                'whatsapp_template_id' => null,
                'whatsapp_template_version_id' => null,
                'fills' => null,
            ])]);
        }

        $twice = DB::table('automations')->select('tenant_id', 'trigger')->groupBy('tenant_id', 'trigger')->havingRaw('count(*) > 1')->exists();

        if ($twice) {
            throw new RuntimeException('A Tenant has two Automations on one trigger: turn one into the other before migrating.');
        }

        Schema::table('automations', function (Blueprint $table) {
            $table->string('timing', 15)->nullable(false)->change();
            $table->dropIndex(['tenant_id', 'trigger']);
            $table->unique(['tenant_id', 'trigger']);
            $table->dropConstrainedForeignId('sms_template_id');
            $table->dropColumn(['channel', 'cap_days', 'moment_cursor']);
        });

        Schema::table('automation_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sms_template_id');
            $table->dropColumn(['channel', 'push_title', 'push_body']);
        });

        Schema::table('automation_firings', function (Blueprint $table) {
            // Null for near tier, which is a condition rather than a Moment.
            $table->unsignedBigInteger('moment_id')->nullable()->change();
            // What the trigger's once rule counts once: a birthday's year, a tier.
            $table->string('occasion', 20)->nullable();
            // Null when it fired; else why not: stale, capped, changed or outlet.
            $table->string('skipped', 10)->nullable();
        });

        DB::statement('create unique index automation_firings_once on automation_firings (automation_id, member_id, occasion) where skipped is null and occasion is not null');
    }

    public function down(): void
    {
        DB::statement('drop index automation_firings_once');

        // Firings with no Moment, and those skipped, had no place before.
        DB::statement('alter table automation_firings disable trigger automation_firings_never_change');
        DB::table('automation_firings')->whereNull('moment_id')->orWhereNotNull('skipped')->delete();
        DB::statement('alter table automation_firings enable trigger automation_firings_never_change');

        Schema::table('automation_firings', function (Blueprint $table) {
            $table->dropColumn(['occasion', 'skipped']);
            $table->unsignedBigInteger('moment_id')->nullable(false)->change();
        });

        Schema::table('automation_runs', function (Blueprint $table) {
            $table->foreignId('sms_template_id')->nullable()->constrained();
            $table->string('channel', 15)->nullable();
            $table->string('push_title', 100)->nullable();
            $table->string('push_body', 300)->nullable();
        });

        Schema::table('automations', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'trigger']);
            $table->index(['tenant_id', 'trigger']);
            $table->foreignId('sms_template_id')->nullable()->constrained();
            $table->string('channel', 15)->nullable();
            $table->unsignedSmallInteger('cap_days')->nullable();
            $table->unsignedBigInteger('moment_cursor')->default(0);
        });

        // The midfi kept an SMS template, not the text: the channel comes back, the template does not.
        foreach (DB::table('automation_runs')->whereNotNull('message')->get(['id', 'message']) as $run) {
            $message = json_decode($run->message, true);
            DB::table('automation_runs')->where('id', $run->id)->update([
                'channel' => self::channelName($message['channels'] ?? []),
                'push_title' => $message['push_title'] ?? null,
                'push_body' => $message['push_body'] ?? null,
            ]);
        }

        foreach (DB::table('automations')->get(['id', 'trigger', 'timing', 'channels']) as $automation) {
            DB::table('automations')->where('id', $automation->id)->update([
                'trigger' => match ($automation->trigger) {
                    'welcome' => 'joined',
                    'first_order' => 'first_visit',
                    'birthday' => $automation->timing === 'month_start' ? 'birthday_month' : 'birthday',
                    default => $automation->trigger,
                },
                'channel' => self::channelName(json_decode((string) $automation->channels, true) ?? []),
            ]);
        }

        Schema::table('automation_runs', function (Blueprint $table) {
            $table->dropColumn(['message', 'changed', 'other_outlet']);
        });

        Schema::table('automations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_template_version_id');
            $table->dropConstrainedForeignId('whatsapp_template_id');
            $table->dropColumn([
                'timing', 'timing_value', 'send_at', 'outlets', 'channels', 'body', 'text', 'encoding', 'no_app_body',
                'no_app_text', 'fills', 'plan',
            ]);
        });
    }

    /**
     * A midfi Automation's or run's channel and SMS template as the message columns: the template's text as it was
     * sent, the brand being the Tenant's name.
     *
     * @return array{channels: string|null, body: string|null, text: string|null, encoding: string|null, push_title: string|null, push_body: string|null}
     */
    private static function message(object $row): array
    {
        $channels = self::CHANNELS[$row->channel] ?? null;
        $sms = $channels !== null && in_array('sms', $channels, true) && $row->template_body !== null
            ? BroadcastText::compose($row->template_body, $row->tenant_name)
            : null;
        $push = $channels !== null && in_array('push', $channels, true);

        return [
            'channels' => $channels === null ? null : json_encode($channels),
            'body' => $sms === null ? null : BroadcastText::body($row->template_body, $row->tenant_name),
            'text' => $sms?->text,
            'encoding' => $sms?->encoding->value,
            'push_title' => $push ? $row->push_title : null,
            'push_body' => $push ? $row->push_body : null,
        ];
    }

    /**
     * @param  list<string>  $channels
     */
    private static function channelName(array $channels): ?string
    {
        $name = array_search($channels, self::CHANNELS, true);

        return $name === false ? null : $name;
    }
};
