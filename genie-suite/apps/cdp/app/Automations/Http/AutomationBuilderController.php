<?php

namespace App\Automations\Http;

use App\Automations\Automation;
use App\Automations\AutomationTrigger;
use App\Automations\Builder\AutomationBuilder;
use App\Automations\Builder\AutomationPlan;
use App\Automations\Builder\AutomationPlanCheck;
use App\Automations\Builder\AutomationReach;
use App\Automations\Builder\CannotSaveAutomation;
use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\Http\BuilderChoices;
use App\Campaigns\Http\CampaignsController;
use App\Campaigns\Http\OfferProps;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The builder's automation mode (CDP prototype v1.1 `campaign-builder.html` with `auto`, K8b), for staff with
 * `campaigns.manage`: New Automation, on a trigger no Automation has yet (one a trigger per Tenant), from All
 * Automations or a goal an Automation would cover; Edit, the Automation as it was saved, at Review with its trigger
 * locked; and Make It Automatic from a Win Back Campaign's page, which opens the Lapsed member Automation (set up or
 * new) at Review with the Campaign's voucher and message. Reach and Cost reads a month of the trigger as the plan
 * changes, with what it still needs (AutomationPlanCheck); Send Test is the Campaign builder's.
 */
final class AutomationBuilderController
{
    /**
     * New Automation: `?trigger=` picks a trigger not yet set up; `?from=` a Win Back Campaign to make automatic.
     */
    public function build(Request $request, BuilderChoices $choices): Response|RedirectResponse
    {
        if ($request->filled('from')) {
            $campaign = self::madeAutomatic($request);

            if ($campaign === null) {
                return to_route('automations.index');
            }

            $lapsed = Automation::query()->where('trigger', AutomationTrigger::Lapsed)->first();

            if ($lapsed !== null) {
                return to_route('automations.edit', ['automation' => $lapsed->id, 'from' => $campaign->id]);
            }

            return $this->page(new AutomationPlan(trigger: AutomationTrigger::Lapsed), null, $campaign, $choices);
        }

        $trigger = AutomationTrigger::tryFrom($request->string('trigger')->value());
        $free = $trigger !== null && in_array($trigger, Automation::freeTriggers(), true);

        return $this->page(new AutomationPlan(trigger: $free ? $trigger : null), null, null, $choices);
    }

    /**
     * Edit: the Automation as it was saved, at Review; with `?from=`, Make It Automatic onto it.
     */
    public function edit(Request $request, Automation $automation, BuilderChoices $choices, OfferProps $offers): Response
    {
        $saved = AutomationPlan::ofAutomation($automation);
        $campaign = $automation->trigger === AutomationTrigger::Lapsed && $request->filled('from') ? self::madeAutomatic($request) : null;

        return $this->page(AutomationPlan::fromArray([...$saved->toArray(), 'step' => 9]), [
            'id' => $automation->id,
            'name' => $automation->name,
            'active' => $automation->isActive(),
            // As it is now, for Make It Automatic's Now and After You Save, and for Save Changes to know what changed.
            'plan' => $saved->toArray(),
            'offer' => $offers->show($automation->toOffer()),
        ], $campaign, $choices);
    }

    /**
     * Turn On Automation.
     */
    public function store(SaveAutomationPlanRequest $request, AutomationBuilder $builder): RedirectResponse
    {
        $plan = $request->plan();

        try {
            $automation = $builder->turnOn(self::user($request)->id, $plan);
        } catch (CannotSaveAutomation $refused) {
            return back()->withErrors([$refused->field => $refused->getMessage()]);
        }

        return to_route('automations.show', $automation)->with('toast', CampaignsController::toast(
            __(':name is on. It sends :timing.', ['name' => $automation->name, 'timing' => self::timing($automation)]),
        ));
    }

    /**
     * Save Changes.
     */
    public function update(SaveAutomationPlanRequest $request, AutomationBuilder $builder, Automation $automation): RedirectResponse
    {
        try {
            $saved = $builder->saveChanges(self::user($request)->id, $request->plan(), $automation);
        } catch (CannotSaveAutomation $refused) {
            return back()->withErrors([$refused->field => $refused->getMessage()]);
        }

        return to_route('automations.show', $saved)->with('toast', CampaignsController::toast($saved->isActive()
            ? __('Changes saved. They apply to the next member it sends to.')
            : __('Changes saved. It stays off until you turn it on.')));
    }

    /**
     * Reach and Cost for a month of the trigger, and what the plan still needs.
     */
    public function reach(SaveAutomationPlanRequest $request, AutomationReach $reach, AutomationPlanCheck $check): JsonResponse
    {
        $plan = $request->plan();

        try {
            return response()->json([
                'reach' => $reach->of($plan),
                'problems' => (object) $check->problems($plan, $request->editing()),
            ]);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['message' => __('The Member facts could not be read just now. Try again in a moment.')], 503);
        }
    }

    /**
     * The Win Back Campaign Make It Automatic was asked from.
     */
    private static function madeAutomatic(Request $request): ?Campaign
    {
        $campaign = Campaign::query()->find($request->integer('from'));

        return $campaign?->goal === CampaignGoal::WinBack ? $campaign : null;
    }

    /**
     * When it sends, as the toast says it: "3 days after their first order, at 10:00am".
     */
    private static function timing(Automation $automation): string
    {
        $text = $automation->trigger->timingText($automation->timing, $automation->timing_value);
        $text = mb_strtolower(mb_substr($text, 0, 1)).mb_substr($text, 1);

        if ($automation->send_at === null) {
            return $text;
        }

        $at = CarbonImmutable::createFromFormat('H:i', $automation->send_at);

        // As the builder writes it, with no :00 on the hour: "at 10am" (`H.hm`).
        return __(':timing, at :time', ['timing' => $text, 'time' => $at instanceof CarbonImmutable ? $at->format($at->minute === 0 ? 'ga' : 'g:ia') : $automation->send_at]);
    }

    /**
     * The builder's page in automation mode: the plan, the triggers it can take, and every choice its steps offer.
     *
     * @param  array<string, mixed>|null  $editing  the Automation as saved, when editing it
     */
    private function page(AutomationPlan $plan, ?array $editing, ?Campaign $from, BuilderChoices $choices): Response
    {
        $carried = $from === null ? null : CampaignPlan::ofCampaign($from);

        return Inertia::render('Automations/Builder', [
            'plan' => $plan->toArray(),
            'editing' => $editing,
            // Make It Automatic: the Campaign's offer and message, which the builder lays over the Automation's.
            'from' => $carried === null || $from === null ? null : [
                'id' => $from->id,
                'name' => $from->name,
                'message' => [...$carried->message()->toArray(), 'sms_own' => $carried->smsOwn, 'push_own' => $carried->pushOwn],
            ],
            'triggers' => $editing === null ? array_map(fn (AutomationTrigger $trigger): string => $trigger->value, Automation::freeTriggers()) : [],
            ...$choices->props($carried?->voucherId ?? $plan->message->voucherId),
        ]);
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
