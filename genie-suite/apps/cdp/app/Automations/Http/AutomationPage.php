<?php

namespace App\Automations\Http;

use App\Automations\Automation;
use App\Automations\AutomationRun;
use App\Automations\Builder\AutomationPlan;
use App\Automations\Builder\AutomationReach;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastText;
use App\Broadcasting\Whatsapp\TemplateViews;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Campaigns\Http\CampaignOutlets;
use App\Campaigns\Http\CampaignPage;
use App\Campaigns\Http\CampaignsController;
use App\Campaigns\Http\OfferProps;
use App\Campaigns\Http\Results;
use App\Customer\BusinessDay;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\MessagingSettings;
use App\Messaging\MessageChannel;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * The Automation page's props (CDP prototype v1.1 `auto.html`, `campaign-page.js` `pageAuto`; K8c): the Campaign
 * page's Active Auto state. What it is (its trigger, Voucher and the days it has run), its Automatic Schedule (when it
 * sends, and to whom and for what a month of the trigger comes to), its figures this month from the warehouse as of
 * the last Closed Day, its recent runs with how far their messages have gone, live from the app's own Deliveries, and
 * its set-up as it was saved.
 */
final readonly class AutomationPage
{
    /** Recent Sends lists this many of its latest runs. */
    public const int RECENT_RUNS = 10;

    public function __construct(
        private Results $results,
        private AutomationReach $reach,
        private BroadcastMessages $messages,
        private MessagingSettings $messaging,
        private OfferProps $offers,
        private CampaignOutlets $outlets,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Automation $automation): array
    {
        $plan = AutomationPlan::ofAutomation($automation);
        $started = $automation->first_fired_at ?? $automation->active_since ?? $automation->created_at;

        return [
            'automation' => [
                'id' => $automation->id,
                'name' => $automation->name,
                'trigger' => $automation->trigger->value,
                'active' => $automation->isActive(),
                'offer' => $this->offers->show($automation->toOffer()),
                // Runs: from its first send; before that, from the day it was turned on.
                'runs' => ['from' => CampaignPage::day($started), 'fired' => $automation->hasFired()],
            ],
            'plan' => $plan->toArray(),
            'template' => $plan->message->whatsappTemplateId === null ? null : WhatsappTemplate::query()->find($plan->message->whatsappTemplateId)?->name,
            // The message it sends, for the slide-in's Set-up Preview (v1.1 `rail2`, C79): its template, the
            // placeholders' examples and the SMS sender's name.
            'preview' => fn (): ?array => self::preview($plan),
            'blanks' => fn (): array => TemplateViews::blanks(),
            'smsFrom' => BroadcastText::brand(),
            // The Automatic Schedule's To and Cost: a month of the trigger, as the builder reads it.
            'schedule' => fn (): ?array => $this->schedule($plan),
            'recent' => fn (): array => $this->recent($automation),
            'figures' => fn (): ?array => $automation->hasFired() ? $this->withDelivered($automation, $this->results->automationPage($automation->id)) : null,
            'outlets' => fn (): array => $this->outlets->all(),
            'channelOrder' => array_map(fn (MessageChannel $channel): string => $channel->value, $this->messaging->rules()->channelOrder),
            'today' => BusinessDay::today()->toDateString(),
            'can' => CampaignsController::can(),
        ];
    }

    /**
     * This month's figures with WhatsApp's Delivered (v1.1 `month.delivered`, CP-35): of its runs that went out this
     * month, the WhatsApp messages delivered, live from the app's own Deliveries as the Campaign page reads its sends'.
     *
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    private function withDelivered(Automation $automation, array $figures): array
    {
        if (! isset($figures['month'])) {
            return $figures;
        }

        $from = CarbonImmutable::parse($figures['month']['from'], BusinessDay::TIMEZONE)->startOfDay();
        $until = CarbonImmutable::parse($figures['month']['until'], BusinessDay::TIMEZONE)->endOfDay();
        /** @var list<int> $sends */
        $sends = Broadcast::query()->whereIn('automation_run_id', $automation->runs()->select('id'))
            ->whereRaw('coalesce(sent_at, send_at) between ? and ?', [$from->utc(), $until->utc()])
            ->pluck('id')->all();
        $progress = $this->messages->progress($sends);

        return [...$figures, 'delivered' => array_sum(array_map(fn (?array $counts): int => $counts['whatsappDelivered'] ?? 0, $progress))];
    }

    /**
     * Its WhatsApp template as the Preview draws it: the version it sends (the one Meta approved, else its latest).
     *
     * @return array<string, mixed>|null
     */
    private static function preview(AutomationPlan $plan): ?array
    {
        $template = $plan->message->whatsappTemplateId === null ? null : WhatsappTemplate::query()->with(['sendable', 'latest'])->find($plan->message->whatsappTemplateId);
        $version = $template?->sendable ?? $template?->latest;

        return $template === null || $version === null ? null : CampaignPage::previewTemplate($template, $version);
    }

    /**
     * The Members a month of the trigger it would message, and what that costs in sen; null when the Member facts
     * cannot be read just now.
     *
     * @return array{members: int, cost: int}|null
     */
    private function schedule(AutomationPlan $plan): ?array
    {
        try {
            $reach = $this->reach->of($plan);
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }

        return $reach === null ? null : ['members' => $reach['will'], 'cost' => $plan->message->channels === [] ? 0 : $reach['cost']];
    }

    /**
     * Its latest runs, the latest first (Recent Sends): when it ran, the Members it fired for, the Moments it skipped
     * by why, what refused it, and how far its message has gone on every channel.
     *
     * @return list<array<string, mixed>>
     */
    private function recent(Automation $automation): array
    {
        $runs = $automation->runs()->with('broadcast')->latest('id')->limit(self::RECENT_RUNS)->get();
        $progress = $this->messages->progress($runs->map(fn (AutomationRun $run): ?int => $run->broadcast?->id)->filter()->values()->all());

        return $runs->map(fn (AutomationRun $run): array => [
            'id' => $run->id,
            'at' => $run->created_at->toIso8601String(),
            'members' => $run->members,
            'skipped' => ['stale' => $run->stale, 'capped' => $run->capped, 'changed' => $run->changed, 'otherOutlet' => $run->other_outlet],
            'failure' => $run->failure,
            'delivered' => $run->delivered_at !== null,
            'counts' => $run->broadcast === null ? null : ($progress[$run->broadcast->id] ?? null),
        ])->values()->all();
    }
}
