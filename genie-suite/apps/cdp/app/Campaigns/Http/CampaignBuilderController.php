<?php

namespace App\Campaigns\Http;

use App\Automations\Automation;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Campaigns\Builder\CampaignBuilder;
use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Builder\CannotEditCampaign;
use App\Campaigns\Builder\PlanCheck;
use App\Campaigns\Builder\ReachEstimate;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Campaigns\CannotSendBroadcast;
use App\Campaigns\Outreach;
use App\Campaigns\SendBroadcast;
use App\Customer\BusinessDay;
use App\Customer\Messaging\TestMessage;
use App\Customer\Messaging\TestSends;
use App\Customer\Offers\OfferKind;
use App\Customer\Push\PushLink;
use App\Customer\Vouchers\VoucherWallets;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\WhatsappText;
use App\Models\User;
use App\Segments\Segment;
use App\Segments\SegmentRun;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Add Campaign and the Campaign builder (CDP prototype v1.1 `add-campaign.html`, `campaign-builder.html`, K5): staff
 * pick a goal, or a past Campaign to duplicate, then build it step by step, the goal's choices filled in for them.
 * A draft is saved at any step and opens where it was left; launching makes the Campaign and its first send. Reach and
 * Cost reads the Member facts as the plan changes; Send Test sends the message as it is to the Test Phones ticked.
 */
final class CampaignBuilderController
{
    /**
     * Add Campaign: the goals, and the Campaigns that can be duplicated. A link from a Voucher or a Segment (Use in a
     * Campaign) skips the goal and opens the builder with it chosen, saying so (`campaign-builder.html` `__PREFILL_TOAST`).
     */
    public function goals(Request $request, VoucherWallets $wallets): Response|RedirectResponse
    {
        if ($request->filled('voucher') || $request->filled('segment')) {
            $segment = $request->filled('segment') ? Segment::query()->active()->find($request->integer('segment')) : null;
            $voucherId = $request->filled('voucher') ? $request->integer('voucher') : null;
            $voucher = $voucherId === null ? null : $wallets->names([$voucherId])[$voucherId] ?? null;
            $added = match (true) {
                $segment !== null && $voucher !== null => __('Segment and voucher added to this campaign'),
                $segment !== null => __('Segment added: :name', ['name' => $segment->displayName()]),
                $voucher !== null => __('Voucher attached: :name', ['name' => $voucher]),
                default => null,
            };
            $route = to_route('campaigns.build', ['goal' => CampaignGoal::Scratch->value, ...$request->only(['voucher', 'segment'])]);

            return $added === null ? $route : $route->with('toast', CampaignsController::toast($added));
        }

        return Inertia::render('Campaigns/Goals', [
            'goal' => $request->string('goal')->value() ?: null,
            'change' => $request->boolean('change'),
            'covers' => self::covers(),
            'past' => Campaign::query()->where('status', '<>', CampaignStatus::Draft)->orderByDesc('id')->limit(200)->get(['id', 'name', 'goal'])
                ->map(fn (Campaign $campaign): array => ['id' => $campaign->id, 'name' => $campaign->name, 'goal' => $campaign->goal->value])->all(),
        ]);
    }

    /**
     * The goals an Automation already covers (`GOAL_AUTO`, CampaignGoal::automationTrigger): Win Back by Lapsed member,
     * First-Timers by After first order. Each names its Automation, one a trigger (K8a), or none when it is not set up.
     *
     * @return array<string, array{trigger: string, automation: array{id: int, name: string, on: bool}|null}>
     */
    private static function covers(): array
    {
        $covers = [];

        foreach (CampaignGoal::cases() as $goal) {
            $trigger = $goal->automationTrigger();

            if ($trigger === null) {
                continue;
            }

            $automation = Automation::query()->where('trigger', $trigger)->first();
            $covers[$goal->value] = [
                'trigger' => $trigger->value,
                'automation' => $automation === null ? null : ['id' => $automation->id, 'name' => $automation->name, 'on' => $automation->isActive()],
            ];
        }

        return $covers;
    }

    /**
     * A new Campaign in the builder: for a goal, whose choices the builder fills in, or a copy of a past Campaign.
     */
    public function build(Request $request, BuilderChoices $choices): Response|RedirectResponse
    {
        $copy = $request->filled('copy') ? Campaign::query()->find($request->integer('copy')) : null;

        if ($copy !== null) {
            $plan = self::copyOf($copy);

            return $this->page($plan, null, false, $choices);
        }

        $goal = CampaignGoal::tryFrom($request->string('goal')->value());

        if ($goal === null) {
            return to_route('campaigns.create');
        }

        // From a Segment or a Voucher, the goal is done and the builder opens on Who (`campaign-builder.html` `B.step=1`).
        // A Segment that is archived, or not the Tenant's, is left for staff to choose.
        $segmentId = $request->filled('segment') ? Segment::query()->active()->find($request->integer('segment'))?->id : null;
        $voucherId = $request->filled('voucher') ? $request->integer('voucher') : null;
        $plan = new CampaignPlan(
            goal: $goal,
            segmentId: $segmentId,
            voucherId: $voucherId,
            step: $segmentId !== null || $voucherId !== null ? 1 : 0,
        );

        return $this->page($plan, null, true, $choices);
    }

    /**
     * A draft, opened at the step it was left; or, through Edit and Edit Next Message (K6c), a launched Campaign with
     * something still to change, opened at Review (or the step asked for) with every step done, its next send's time
     * in When.
     */
    public function resume(Request $request, Campaign $campaign, BuilderChoices $choices): Response|RedirectResponse
    {
        $editing = $campaign->status !== CampaignStatus::Draft;

        if ($editing && ! CampaignBuilder::editable($campaign)) {
            return to_route('campaigns.show', $campaign);
        }

        $plan = $editing ? self::editOf($campaign) : ($campaign->draft === null
            ? new CampaignPlan(name: $campaign->name, goal: $campaign->goal, voucherId: $campaign->voucher_id)
            : CampaignPlan::fromArray($campaign->draft));

        // The Campaign page's Set So Far, and Edit Next Message, open the step a row needs (`?step=`, from 0).
        if ($request->filled('step')) {
            $plan = CampaignPlan::fromArray([...$plan->toArray(), 'step' => max(0, $request->integer('step'))]);
        }

        return $this->page($plan, $campaign, false, $choices);
    }

    /**
     * Save Changes (K6c): a launched Campaign's plan, checked whole, onto the Campaign and its next send.
     */
    public function saveChanges(SaveCampaignPlanRequest $request, CampaignBuilder $builder, Campaign $campaign): RedirectResponse
    {
        try {
            $saved = $builder->saveChanges(self::user($request)->id, $request->plan(), $campaign);
        } catch (CannotEditCampaign $refused) {
            return back()->withErrors([$refused->field => $refused->getMessage()]);
        }

        $next = CampaignBuilder::nextSend($saved);

        return to_route('campaigns.show', $saved)->with('toast', CampaignsController::toast($next === null
            ? __('Changes to :name saved.', ['name' => $saved->name])
            : __('Changes saved. They apply from the next send, :at.', ['at' => $next->send_at->setTimezone(BusinessDay::TIMEZONE)->format('j M Y, g:ia')])));
    }

    /**
     * Delete Draft (K6c).
     */
    public function destroy(Request $request, CampaignBuilder $builder, Campaign $campaign): RedirectResponse
    {
        try {
            $builder->deleteDraft(self::user($request)->id, $campaign);
        } catch (CannotEditCampaign $refused) {
            return back()->withErrors([$refused->field => $refused->getMessage()]);
        }

        return to_route('campaigns.index')->with('toast', CampaignsController::toast(__(':name deleted.', ['name' => $campaign->name])));
    }

    /**
     * Save as Draft: the plan as it is, at its step.
     */
    public function saveDraft(SaveCampaignPlanRequest $request, CampaignBuilder $builder, ?Campaign $campaign = null): RedirectResponse
    {
        if ($campaign !== null && $campaign->status !== CampaignStatus::Draft) {
            return back()->withErrors(['campaign' => __('This Campaign has been launched, so it is no longer a draft.')]);
        }

        $saved = $builder->saveDraft(self::user($request)->id, $request->plan(), $campaign);

        return to_route('campaigns.drafts.edit', $saved)->with('toast', CampaignsController::toast(
            __(':name saved. It is under Drafts in Campaigns.', ['name' => $saved->name]),
        ));
    }

    /**
     * Send Now, Schedule or Start Campaign: once nothing is missing, the Campaign and its first send.
     */
    public function launch(SaveCampaignPlanRequest $request, CampaignBuilder $builder, ?Campaign $campaign = null): RedirectResponse
    {
        if ($campaign !== null && $campaign->status !== CampaignStatus::Draft) {
            return back()->withErrors(['campaign' => __('This Campaign has been launched, so it is no longer a draft.')]);
        }

        $plan = $request->plan();
        [$launched, $broadcast] = $builder->launch(self::user($request)->id, $plan, $campaign);
        $route = to_route('campaigns.show', $launched);

        if ($broadcast === null) {
            return $route->with('toast', CampaignsController::toast($launched->status === CampaignStatus::Running
                ? __(':name started.', ['name' => $launched->name])
                : __(':name starts on :date.', ['name' => $launched->name, 'date' => $launched->starts_on?->format('j M Y')])));
        }

        if ($plan->sendAt() === null) {
            SendBroadcast::start($broadcast);

            return $route->with('toast', CampaignsController::toast(__(':name is sending.', ['name' => $launched->name])));
        }

        return $route->with('toast', CampaignsController::toast(__(':name scheduled for :at.', [
            'name' => $launched->name,
            'at' => $broadcast->send_at->setTimezone(BusinessDay::TIMEZONE)->format('j M Y, g:ia'),
        ])));
    }

    /**
     * Reach and Cost as the plan stands, and what it still needs before it can launch (PlanCheck, the launch's own
     * check), so the builder marks the steps in the server's words while staff work.
     */
    public function reach(SaveCampaignPlanRequest $request, ReachEstimate $estimate, PlanCheck $check): JsonResponse
    {
        $plan = $request->plan();

        try {
            return response()->json([
                'reach' => $estimate->of($plan, $request->filled('campaign') ? $request->integer('campaign') : null),
                'problems' => (object) $check->problems($plan),
            ]);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['message' => __('The Member facts could not be read just now. Try again in a moment.')], 503);
        }
    }

    /**
     * Send Test: the message as it is, on each of its channels, to the Test Phones ticked and any typed for this test
     * only. A test gives nothing, so the Voucher's blanks are its name and the fallback.
     */
    public function test(SaveCampaignPlanRequest $request, TestSends $tests, VoucherWallets $wallets): RedirectResponse
    {
        $plan = $request->plan();

        return TestSendReply::to(function () use ($plan, $request, $tests, $wallets): array {
            $voucher = $plan->voucherId === null ? null : $wallets->voucher($plan->voucherId);
            $fills = array_map(fn (Fill $fill): Fill => match ($fill->source) {
                FillSource::VoucherName => new Fill(FillSource::Text, $fill->fallback, $voucher['name'] ?? null),
                FillSource::VoucherExpiry => new Fill(FillSource::Text, $fill->fallback),
                default => $fill,
            }, $plan->fills);

            if ($plan->channels === []) {
                throw new CannotSendBroadcast(__('Choose how members get it.'));
            }

            $message = new TestMessage(
                sms: $plan->sends(MessageChannel::Sms) ? Outreach::compose($plan->smsBody ?? throw new CannotSendBroadcast(__('Add the SMS text.'))) : null,
                push: $plan->sends(MessageChannel::Push) ? Outreach::composePush((string) $plan->pushTitle, $plan->pushBody ?? throw new CannotSendBroadcast(__('Add the push text.'))) : null,
                link: PushLink::of($plan->voucherId === null ? null : OfferKind::Voucher, $plan->voucherId),
                whatsapp: $plan->sends(MessageChannel::Whatsapp) ? self::whatsapp($plan, $fills) : null,
                fills: $fills,
            );

            return $tests->send($message, $request->testPhones(), $request->testOnce(), self::user($request)->id);
        });
    }

    /**
     * The template's approved version with the fills of its blanks, as a test sends it.
     *
     * @param  array<string, Fill>  $fills
     *
     * @throws CannotSendBroadcast
     */
    private static function whatsapp(CampaignPlan $plan, array $fills): WhatsappText
    {
        $template = $plan->whatsappTemplateId === null ? null : WhatsappTemplate::query()->active()->with('sendable')->find($plan->whatsappTemplateId);
        $version = $template?->sendable ?? throw new CannotSendBroadcast(__('Choose an approved WhatsApp template.'));
        $content = $version->content();
        $used = [];

        foreach ($content->blanks() as $blank) {
            $used[$blank] = $fills[$blank] ?? throw new CannotSendBroadcast(__('Choose what fills {{:blank}} in the WhatsApp template.', ['blank' => $blank]));
        }

        return new WhatsappText($version->id, $template->meta_name, $template->language, $content, $used, null);
    }

    /**
     * A past Campaign as a new plan (Duplicate): the plan it was launched with, its name marked a copy, from the first
     * step.
     */
    private static function copyOf(Campaign $campaign): CampaignPlan
    {
        return CampaignPlan::fromArray([...CampaignPlan::ofCampaign($campaign)->toArray(), 'name' => __(':name (copy)', ['name' => $campaign->name]), 'step' => 0]);
    }

    /**
     * A launched Campaign as the builder edits it: the plan it runs on, at Review, its next send's day and time in
     * When (Send Now is not offered).
     */
    private static function editOf(Campaign $campaign): CampaignPlan
    {
        $plan = CampaignPlan::ofCampaign($campaign)->toArray();
        $next = CampaignBuilder::nextSend($campaign);
        $at = $next?->send_at->setTimezone(BusinessDay::TIMEZONE);

        return CampaignPlan::fromArray([
            ...$plan,
            'name' => $campaign->name,
            // Past the last step: the builder opens its last, Review.
            'step' => 9,
            ...($at === null ? [] : [
                'when' => $campaign->timing === CampaignTiming::Repeating ? 'repeat' : 'later',
                'send_on' => $at->toDateString(),
                'send_time' => $at->format('H:i'),
            ]),
        ]);
    }

    /**
     * The builder's page: the plan, and every choice its steps offer.
     */
    private function page(CampaignPlan $plan, ?Campaign $draft, bool $fresh, BuilderChoices $choices): Response
    {
        return Inertia::render('Campaigns/Builder', [
            'plan' => $plan->toArray(),
            'fresh' => $fresh,
            'draft' => $draft === null || $draft->status !== CampaignStatus::Draft ? null : ['id' => $draft->id, 'name' => $draft->name],
            'editing' => $draft === null || $draft->status === CampaignStatus::Draft ? null : [
                'id' => $draft->id,
                'name' => $draft->name,
                'nextAt' => CampaignBuilder::nextSend($draft)?->send_at->toIso8601String(),
                'offerFixed' => $draft->isOfferFixed(),
                'started' => $draft->status !== CampaignStatus::Scheduled,
            ],
            'segments' => self::segments(),
            'cover' => $draft !== null && $draft->status !== CampaignStatus::Draft ? null : self::cover($plan->goal),
            ...$choices->props($plan->voucherId),
        ]);
    }

    /**
     * The Automation that already messages a goal's members while it is on (v1.1 `cover()`, L272), for the Goal
     * step's notice; null for a goal no Automation covers, or one whose Automation is off or not set up.
     *
     * @return array{id: int, name: string, trigger: string}|null
     */
    private static function cover(CampaignGoal $goal): ?array
    {
        $cover = self::covers()[$goal->value] ?? null;
        $automation = $cover['automation'] ?? null;

        if ($cover === null || $automation === null || ! $automation['on']) {
            return null;
        }

        return ['id' => $automation['id'], 'name' => $automation['name'], 'trigger' => $cover['trigger']];
    }

    /**
     * The Segments a Campaign can choose, each with how many it matched on its latest run, under its name in the
     * dropdown (v1.1 "N members", W12).
     *
     * @return list<array{id: int, name: string, prebuilt: string|null, members: int|null}>
     */
    private static function segments(): array
    {
        $segments = Segment::query()->active()->get();
        $members = SegmentRun::latestMembers($segments->modelKeys());

        return $segments
            ->map(fn (Segment $segment): array => ['id' => $segment->id, 'name' => $segment->displayName(), 'prebuilt' => $segment->prebuilt_key, 'members' => $members[$segment->id] ?? null])
            ->sortBy(fn (array $segment): string => mb_strtolower($segment['name']))->values()->all();
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
