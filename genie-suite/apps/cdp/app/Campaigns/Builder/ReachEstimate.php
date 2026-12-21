<?php

namespace App\Campaigns\Builder;

use App\Broadcasting\BroadcastText;
use App\Campaigns\PreferredOutlets;
use App\Campaigns\RecentOverlap;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SmsDeliveries;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Segments\Rules;
use App\Segments\Segment;
use App\Segments\SegmentFacts;
use App\Tenancy\CurrentTenant;
use App\Warehouse\FactsAsOf;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * Who a plan would message and what it would cost (`campaign-builder.html` `figs()`, Reach and Cost), from the Member
 * facts of the last Closed Day: the Segment's Members, each on the first of the plan's channels, in the Tenant's
 * Channel Order, that reaches them (ADR-046); those left out for a same-goal message in the last 14 days, when the
 * plan leaves them out (K2d); whom each channel could reach on its own, for the channel cards; and the cost at most,
 * as the payment check is asked it (SendCost): SMS by its parts at the gateway's rate, the SMS Without the App's parts
 * for those it goes to, WhatsApp at its rate, push free. The weekly limit is counted as each Member is sent to, so it
 * is not estimated here.
 */
final readonly class ReachEstimate
{
    public function __construct(
        private SegmentFacts $facts,
        private RecentOverlap $overlap,
        private MessagingSettings $messaging,
        private SmsDeliveries $sms,
        private Container $container,
        private CurrentTenant $tenant,
    ) {}

    /**
     * @return array{asOf: string|null, members: int, will: int, by: array<string, int>, reachable: array<string, int>, noConsent: int, noChannel: int, outletOut: int, smsNoApp: int, overlap: array{members: int, sender: array{kind: 'campaign'|'automation', id: int, name: string}|null, leftOut: bool}|null, cost: int, costBy: array<string, int>, whatsappDailyLimit: int|null}|null null without a Segment
     */
    public function of(CampaignPlan $plan, ?int $campaignId): ?array
    {
        $segment = $plan->segmentId === null ? null : Segment::query()->active()->with('latestVersion')->find($plan->segmentId);

        if ($segment === null) {
            return null;
        }

        $asOf = FactsAsOf::latest();
        $segmentRules = $segment->latestVersion->rules();
        $recent = $asOf === null ? [] : $this->overlap->members($plan->goal, $campaignId, $this->facts->memberIds($plan->audience($segmentRules), $asOf->date));
        $leaveOut = $plan->leaveOutRecent && $recent !== [];

        return [
            ...$this->figures($plan->message(), $segmentRules, $plan->preferredOutlets(), null, $leaveOut ? $recent : []),
            'overlap' => $recent === [] ? null : ['members' => count($recent), 'sender' => $this->overlap->latest($plan->goal, $campaignId), 'leftOut' => $leaveOut],
        ];
    }

    /**
     * Who a message would reach and what it would cost: the Members of these rules, or of those only `$among` (an
     * Automation's month of its trigger, K8b), narrowed to the Preferred Outlet, less `$leaveOut`.
     *
     * @param  list<string>|null  $outlets  the Preferred Outlet, null for every outlet
     * @param  list<string>|null  $among
     * @param  list<string>  $leaveOut
     * @return array{asOf: string|null, members: int, will: int, by: array<string, int>, reachable: array<string, int>, noConsent: int, noChannel: int, outletOut: int, smsNoApp: int, cost: int, costBy: array<string, int>, whatsappDailyLimit: int|null}
     */
    public function figures(PlanMessage $message, Rules $base, ?array $outlets, ?array $among = null, array $leaveOut = []): array
    {
        $asOf = FactsAsOf::latest();
        $order = $this->order($message);
        $empty = array_fill_keys($order, 0);
        $offered = array_map(fn (MessageChannel $channel): string => $channel->value, MessageChannel::cases());

        if ($asOf === null) {
            return [
                'asOf' => null, 'members' => 0, 'will' => 0, 'by' => $empty, 'reachable' => array_fill_keys($offered, 0), 'noConsent' => 0, 'noChannel' => 0, 'outletOut' => 0, 'smsNoApp' => 0,
                'cost' => 0, 'costBy' => $empty, 'whatsappDailyLimit' => $this->dailyLimit($message),
            ];
        }

        $rules = PreferredOutlets::narrow($base, $outlets);
        $outletOut = $outlets === null ? 0 : $this->facts->count($base, $asOf->date, $among) - $this->facts->count($rules, $asOf->date, $among);
        $split = $this->facts->split($rules, $asOf->date, $order, $leaveOut, $among);
        $smsNoApp = $message->voucherId !== null && $message->noAppBody !== null ? $split['smsNoApp'] : 0;
        $costBy = $this->costs($message, $split['by'], $smsNoApp);

        return [
            'asOf' => $asOf->date->toDateString(),
            'members' => $split['members'] + count($leaveOut) + $outletOut,
            'will' => array_sum($split['by']),
            'by' => $split['by'],
            'reachable' => array_intersect_key($split['reachable'], array_flip($offered)),
            'noConsent' => $split['noConsent'],
            'noChannel' => $split['noChannel'],
            'outletOut' => $outletOut,
            'smsNoApp' => $message->voucherId !== null && $message->sends(MessageChannel::Sms) ? $split['smsNoApp'] : 0,
            'cost' => array_sum($costBy),
            'costBy' => $costBy,
            'whatsappDailyLimit' => $this->dailyLimit($message),
        ];
    }

    /**
     * The plan's channels in the Tenant's Channel Order.
     *
     * @return list<string>
     */
    private function order(PlanMessage $message): array
    {
        $order = array_filter($this->messaging->rules()->channelOrder, fn (MessageChannel $channel): bool => $message->sends($channel));

        return array_values(array_map(fn (MessageChannel $channel): string => $channel->value, $order));
    }

    /**
     * Each channel's cost at most, in sen.
     *
     * @param  array<string, int>  $by
     * @return array<string, int>
     */
    private function costs(PlanMessage $message, array $by, int $smsNoApp): array
    {
        $brand = BroadcastText::brand();
        $parts = fn (?string $body): int => $body === null ? 0 : BroadcastText::parts(BroadcastText::compose($body, $brand));

        return array_map(fn (string $channel): int => match ($channel) {
            'sms' => (int) ceil((($by['sms'] - $smsNoApp) * $parts($message->smsBody) + $smsNoApp * $parts($message->noAppBody)) * ($this->sms->ratePerPart() ?? 0)),
            'whatsapp' => (int) ceil($by['whatsapp'] * $this->whatsappRate()),
            default => 0,
        }, array_combine(array_keys($by), array_keys($by)));
    }

    private function whatsappRate(): float
    {
        try {
            return (float) $this->container->make(WhatsappGateway::class)->ratePerMessage();
        } catch (LogicException) {
            return 0.0;
        }
    }

    /**
     * Meta's daily limit on the Tenant's WhatsApp number, when the plan sends WhatsApp.
     */
    private function dailyLimit(PlanMessage $message): ?int
    {
        if (! $message->sends(MessageChannel::Whatsapp)) {
            return null;
        }

        try {
            return $this->container->make(WhatsappGateway::class)->dailyLimit($this->tenant->id());
        } catch (LogicException) {
            return null;
        }
    }
}
