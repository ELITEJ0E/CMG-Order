<?php

namespace App\Campaigns\Http;

use App\Automations\Automation;
use App\Automations\AutomationTrigger;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Broadcasting\BroadcastText;
use App\Broadcasting\Whatsapp\TemplateImages;
use App\Broadcasting\Whatsapp\TemplateViews;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplateVersion;
use App\Campaigns\Builder\CampaignBuilder;
use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Builder\PlanCheck;
use App\Campaigns\Builder\ReachEstimate;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignFunnel;
use App\Campaigns\CampaignGoal;
use App\Campaigns\CampaignLifecycle;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Campaigns\FollowUpAudience;
use App\Campaigns\FollowUpMessage;
use App\Campaigns\SendCost;
use App\Customer\BusinessDay;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\TestSends;
use App\Customer\Vouchers\VoucherWallets;
use App\Messaging\MessageChannel;
use App\Segments\Segment;
use App\Segments\SegmentRun;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Genie\Auth\Access\Permission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;

/**
 * The Campaign page's props (CDP prototype v1.1 `campaign.html`, `campaign-page.js`; K6), for every state: a draft's
 * plan and what it still needs; a scheduled Campaign's plan, with who it would reach and what it would cost; its sends,
 * each with how far it has gone on every channel, live from the app's own Deliveries, so a send going out can be
 * watched; and, from the warehouse as of the last Closed Day, its results, From Message to Order and its trend.
 */
final readonly class CampaignPage
{
    public function __construct(
        private PlanCheck $check,
        private ReachEstimate $reach,
        private Results $results,
        private BroadcastMessages $messages,
        private MessagingSettings $messaging,
        private VoucherWallets $wallets,
        private CampaignOutlets $outlets,
        private GoalResult $goals,
        private FollowUpAudience $followUps,
        private SendCost $cost,
        private TestSends $tests,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Campaign $campaign): array
    {
        $campaign->load('creator');
        /** @var Collection<int, Broadcast> $sends */
        $sends = $campaign->broadcasts()->with('segment')->orderBy('send_at')->orderBy('id')->get();
        $plan = CampaignPlan::ofCampaign($campaign);
        $draft = $campaign->status === CampaignStatus::Draft;
        $started = $sends->contains(fn (Broadcast $send): bool => in_array($send->status, [BroadcastStatus::Sending, BroadcastStatus::Sent], true));
        $rules = $this->messaging->rules();

        return [
            'campaign' => $this->campaign($campaign, $sends, $plan),
            'sends' => fn (): array => $this->sends($sends),
            'plan' => $plan->toArray(),
            'problems' => $draft ? (object) $this->check->problems($plan) : (object) [],
            // Who the plan would reach and what it would cost, until its first send has gone out: Pre-Send Readiness and
            // First Message read it, and a draft's Who row.
            'estimate' => fn (): ?array => $started || $plan->isSelfPromote() ? null : $this->estimate($plan, $campaign->id),
            // A self-promote Campaign's Promotion Spend is paid up front, so its trend's ROI counts it from the first day.
            'figures' => fn (): ?array => $started || ($plan->isSelfPromote() && ! $draft)
                ? $this->results->campaignPage(
                    $campaign->id,
                    $plan->isSelfPromote() ? (int) round((float) $campaign->promotion_spend * 100) : 0,
                    $this->goal($campaign, $sends),
                )
                : null,
            'followUp' => fn (): ?array => $this->followUp($campaign, $sends),
            // View N Failed Members (CP-27; v1.1 `failReasons`): the Members a WhatsApp failed for, live, each once, and All
            // Members narrowed to them, for staff who see Members' details.
            'failedMembers' => fn (): ?array => $started ? $this->failedMembers($campaign, $sends) : null,
            // Make It Automatic (K8b): a Win Back Campaign's, with the Lapsed member Automation it updates, once set up.
            'makeAutomatic' => fn (): ?array => $campaign->goal === CampaignGoal::WinBack ? ['automation' => self::lapsed()] : null,
            // Send Test, from a scheduled Campaign's First Message (K6c).
            'testPhones' => fn (): array => $campaign->status === CampaignStatus::Scheduled && ! $started ? $this->tests->phones() : [],
            'template' => $this->template($plan, $sends),
            'blanks' => TemplateViews::blanks(),
            'smsFrom' => BroadcastText::brand(),
            'outlets' => fn (): array => $this->outlets->all(),
            'rules' => ['quietFrom' => $rules->quietFrom, 'quietUntil' => $rules->quietUntil],
            'channelOrder' => array_map(fn (MessageChannel $channel): string => $channel->value, $rules->channelOrder),
            'today' => BusinessDay::today()->toDateString(),
            'can' => CampaignsController::can(),
        ];
    }

    /**
     * @param  Collection<int, Broadcast>  $sends
     * @return array{count: int, href: string}|null
     */
    private function failedMembers(Campaign $campaign, Collection $sends): ?array
    {
        if (! Gate::allows(Permission::ViewMemberPersonalData->value)) {
            return null;
        }

        $count = $this->messages->whatsappFailedMembers(array_values($sends->modelKeys()));

        return $count > 0 ? ['count' => $count, 'href' => '/members?whatsappFailed='.$campaign->id] : null;
    }

    /**
     * Its Goal Result, from its first day (its first message's, or a self-promote Campaign's) to the last Closed Day or
     * its last day, whichever is first; none before that first day has closed.
     *
     * @param  Collection<int, Broadcast>  $sends
     * @return Closure(CampaignFunnel|null, string): (array<string, mixed>|null)
     */
    private function goal(Campaign $campaign, Collection $sends): Closure
    {
        $first = $campaign->timing === CampaignTiming::SelfPromote ? $campaign->starts_on
            : $sends->whereNotNull('started_at')->min('started_at');
        $startedOn = $first === null ? null : self::day($first);
        $last = $campaign->ended_at ?? ($campaign->timing === CampaignTiming::SelfPromote ? $campaign->ends_on : null);

        return function (?CampaignFunnel $funnel, string $asOf) use ($campaign, $startedOn, $last): ?array {
            if ($startedOn === null || $startedOn > $asOf) {
                return null;
            }

            $until = $last === null ? $asOf : min($asOf, self::day($last));

            return $this->goals->of($campaign, $funnel, $startedOn, $until);
        };
    }

    /**
     * Follow Up (K6c): while the Campaign runs, once it has messaged someone and until it has been followed up, how
     * many each choice reaches, the day *have not ordered since* counts from, and what a Member's message costs at
     * most, in sen, on its latest send's channels, and the message it sends (FollowUpMessage): the Reminder starter, or
     * No voucher: come by soon, once approved. An announcement asks nothing of its Members, so is not followed up.
     *
     * @param  Collection<int, Broadcast>  $sends
     * @return array{since: string|null, notOrdered: int, notUsed: int|null, perMember: float, message: array<string, mixed>}|null
     */
    private function followUp(Campaign $campaign, Collection $sends): ?array
    {
        $latest = $sends->whereNull('follow_up')
            ->filter(fn (Broadcast $send): bool => in_array($send->status, [BroadcastStatus::Sending, BroadcastStatus::Sent], true))
            ->sortBy('started_at')->last();
        $followed = $sends->whereNotNull('follow_up')
            ->contains(fn (Broadcast $send): bool => ! in_array($send->status, [BroadcastStatus::Cancelled, BroadcastStatus::Failed], true));

        if ($campaign->status !== CampaignStatus::Running || $campaign->goal === CampaignGoal::Announcement || $latest === null || $followed) {
            return null;
        }

        $counts = $this->followUps->counts($campaign);
        $message = FollowUpMessage::of($campaign, $latest);
        $columns = $message->columns;
        $version = $message->template?->sendable;

        return [
            'since' => $counts['since']?->toIso8601String(),
            'notOrdered' => $counts['notOrdered'],
            'notUsed' => $counts['notUsed'],
            'perMember' => $this->cost->perMember($latest),
            'message' => [
                'channels' => $latest->channels?->map(fn (MessageChannel $channel): string => $channel->value)->values()->all() ?? [],
                'sms' => $columns['body'],
                'push' => $columns['push_title'] === null && $columns['push_body'] === null ? null : ['title' => (string) $columns['push_title'], 'body' => (string) $columns['push_body']],
                // The starter it sends, once approved; until then the page's own template.
                'starter' => $message->template === null || $version === null ? null : self::previewTemplate($message->template, $version),
            ],
        ];
    }

    /**
     * @param  Collection<int, Broadcast>  $sends
     * @return array<string, mixed>
     */
    private function campaign(Campaign $campaign, Collection $sends, CampaignPlan $plan): array
    {
        $details = $campaign->goal_details ?? [];
        $segment = $sends->whereNull('follow_up')->last()?->segment
            ?? ($plan->segmentId === null ? null : Segment::query()->find($plan->segmentId));
        $voucher = $campaign->voucher_id === null ? null : $this->wallets->voucher($campaign->voucher_id);

        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'status' => $campaign->status->value,
            'goal' => $campaign->goal->value,
            'timing' => $campaign->timing?->value,
            'repeat' => $campaign->repeat?->value,
            'occasion' => $details['occasion'] ?? null,
            'dayparts' => $details['dayparts'] ?? [],
            'days' => $details['days'] ?? [],
            'hours' => $details['hours'] ?? null,
            'outlet' => $details['outlet'] ?? null,
            'outlets' => $campaign->outlets,
            'places' => $campaign->places ?? [],
            'promotionSpend' => $campaign->promotion_spend === null ? null : (int) round((float) $campaign->promotion_spend * 100),
            'voucher' => $campaign->voucher_id === null ? null : [
                'id' => $campaign->voucher_id,
                'name' => $voucher['name'] ?? __('Voucher :id', ['id' => $campaign->voucher_id]),
                'kind' => $voucher['kind'] ?? null,
                // Its kind as staff name it: the links row's tip and Set So Far's line under it (W12).
                'type' => $voucher['type'] ?? null,
            ],
            // Its link's tip names how many it matched on its latest run (W12, v1.1 "Open segment (N members)").
            'segment' => $segment === null ? null : [
                'id' => $segment->id,
                'name' => $segment->displayName(),
                'archived' => $segment->isArchived(),
                'members' => SegmentRun::latestMembers([$segment->id])[$segment->id] ?? null,
            ],
            'runs' => self::runs($campaign, $sends),
            // Edit and Edit Next Message (K6c).
            'editable' => CampaignBuilder::editable($campaign),
            'createdBy' => $campaign->creator->name,
            'createdAt' => $campaign->created_at->toIso8601String(),
        ];
    }

    /**
     * The days it runs, as the link row shows them: from its first send (or a self-promote Campaign's first day) to the
     * day it ended, its last day, or a send-once Campaign's last send and the 14 days its orders are credited after it.
     * All Campaigns' Starts and Ends too (K7).
     *
     * @param  Collection<int, Broadcast>  $sends
     * @return array{from: string, until: string|null}|null
     */
    public static function runs(Campaign $campaign, Collection $sends): ?array
    {
        $first = $sends->whereNull('follow_up')->reject(fn (Broadcast $send): bool => $send->status === BroadcastStatus::Cancelled)->first();
        $from = $campaign->timing === CampaignTiming::SelfPromote ? $campaign->starts_on : $first?->send_at;

        if ($from === null) {
            return null;
        }

        $last = $sends->reject(fn (Broadcast $send): bool => $send->status === BroadcastStatus::Cancelled)->max('send_at');
        $until = $campaign->ended_at ?? $campaign->ends_on
            ?? ($campaign->timing === CampaignTiming::Once && $last !== null ? CarbonImmutable::parse($last)->addDays(CampaignLifecycle::runsOnDays($campaign)) : null);

        return ['from' => self::day($from), 'until' => $until === null ? null : self::day($until)];
    }

    /**
     * Each send, oldest first, with how far it has gone on every channel once it has started: Queued (some of them
     * held for the quiet hours or the WhatsApp daily limit), Sent, WhatsApp's Delivered, Failed, and what it has cost
     * so far, in sen.
     *
     * @param  Collection<int, Broadcast>  $sends
     * @return list<array<string, mixed>>
     */
    private function sends(Collection $sends): array
    {
        $started = $sends->reject(fn (Broadcast $send): bool => $send->status === BroadcastStatus::Scheduled || $send->status === BroadcastStatus::Cancelled)->modelKeys();
        $progress = $this->messages->progress($started);
        $number = 0;

        return $sends->map(function (Broadcast $send) use ($progress, &$number): array {
            $followUp = $send->follow_up !== null;
            $number += $followUp ? 0 : 1;

            return [
                'id' => $send->id,
                'no' => $followUp ? null : $number,
                'followUp' => $followUp,
                'status' => $send->status->value,
                'failure' => $send->failure,
                'sendAt' => $send->send_at->toIso8601String(),
                'startedAt' => $send->started_at?->toIso8601String(),
                'finishedAt' => $send->finished_at?->toIso8601String(),
                'channels' => $send->channels?->map(fn (MessageChannel $channel): string => $channel->value)->values()->all() ?? [],
                'recipients' => $send->recipients,
                'leftOutRecent' => $send->left_out_recent,
                'counts' => $progress[$send->id] ?? null,
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function estimate(CampaignPlan $plan, int $campaignId): ?array
    {
        try {
            return $this->reach->of($plan, $campaignId);
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * The WhatsApp message as it goes out: the version its latest send pinned, or for one not sent yet, the template's
     * approved version (its latest while Meta has approved none).
     *
     * @param  Collection<int, Broadcast>  $sends
     * @return array{name: string, content: array<string, mixed>}|null
     */
    private function template(CampaignPlan $plan, Collection $sends): ?array
    {
        $pinned = $sends->whereNull('follow_up')->whereNotNull('whatsapp_template_version_id')->last()?->whatsapp_template_version_id;
        $version = $pinned === null ? null : WhatsappTemplateVersion::query()->with('template')->find($pinned);
        $template = $version?->template ?? ($plan->whatsappTemplateId === null ? null : WhatsappTemplate::query()->with(['sendable', 'latest'])->find($plan->whatsappTemplateId));
        $version ??= $template?->sendable ?? $template?->latest;

        if ($template === null || $version === null) {
            return null;
        }

        return self::previewTemplate($template, $version);
    }

    /**
     * A template as the Preview draws it: its name and the version's content. An Automation's page shares it (W12).
     *
     * @return array{name: string, content: array{header_type: string, header_text: string|null, header_image_url: string|null, body: string, footer: string|null, buttons: mixed}}
     */
    public static function previewTemplate(WhatsappTemplate $template, WhatsappTemplateVersion $version): array
    {
        return [
            'name' => $template->name,
            'content' => [
                'header_type' => $version->header_type->value,
                'header_text' => $version->header_text,
                'header_image_url' => TemplateImages::url($version->header_image),
                'body' => $version->body,
                'footer' => $version->footer,
                'buttons' => $version->buttons,
            ],
        ];
    }

    public static function day(CarbonInterface $at): string
    {
        return CarbonImmutable::instance($at)->setTimezone(BusinessDay::TIMEZONE)->toDateString();
    }

    /**
     * The Lapsed member Automation, if set up, for Make It Automatic's line.
     *
     * @return array{id: int, name: string, on: bool}|null
     */
    private static function lapsed(): ?array
    {
        $automation = Automation::query()->where('trigger', AutomationTrigger::Lapsed)->first();

        return $automation === null ? null : ['id' => $automation->id, 'name' => $automation->name, 'on' => $automation->isActive()];
    }
}
