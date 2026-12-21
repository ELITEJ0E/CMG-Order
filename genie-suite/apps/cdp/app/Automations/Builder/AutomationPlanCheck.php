<?php

namespace App\Automations\Builder;

use App\Automations\Automation;
use App\Automations\AutomationTiming;
use App\Automations\AutomationTrigger;
use App\Campaigns\Builder\MessageCheck;

/**
 * What an Automation's plan still needs before it can be turned on or saved (`campaign-builder.html` `errs()` with
 * `auto`, K8b), in the builder's words, by the field that needs it: a trigger no other Automation has (one a trigger
 * per Tenant), kept when editing; a name; a timing the trigger takes (AutomationTrigger::allows); a set Send At that is
 * one of the half-hours offered; then the Preferred Outlet, the offer and the message, as a Campaign's.
 */
final readonly class AutomationPlanCheck
{
    public function __construct(private MessageCheck $message) {}

    /**
     * @return array<string, string> by field, in step order
     */
    public function problems(AutomationPlan $plan, ?Automation $editing = null): array
    {
        $problems = [];
        $add = function (string $field, string $message) use (&$problems): void {
            $problems[$field] ??= $message;
        };

        $trigger = $plan->trigger;

        if ($trigger === null) {
            $add('trigger', __('Choose what starts it.'));

            return $problems;
        }

        if ($editing !== null && $trigger !== $editing->trigger) {
            $add('trigger', __('An automation keeps its trigger. To use another, set up a new automation.'));
        } elseif ($editing === null && ($taken = Automation::query()->where('trigger', $trigger)->first()) !== null) {
            $add('trigger', __(':name already runs on this trigger. Edit it instead.', ['name' => $taken->name]));
        }

        if ($plan->name === '') {
            $add('name', __('Add an automation name.'));
        }

        $this->timing($plan, $trigger, $add);

        if ($plan->outlets === []) {
            $add('outlets', __('Choose at least one outlet, or switch to All Outlets.'));
        }

        $this->message->problems($plan->message, $add);

        return $problems;
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private function timing(AutomationPlan $plan, AutomationTrigger $trigger, callable $add): void
    {
        $timing = $plan->timing;

        if ($timing === null || ! in_array($timing, $trigger->timings(), true)) {
            $add('timing', __('Choose when it sends.'));

            return;
        }

        if (! $trigger->allows($timing, $plan->timingValue)) {
            [$min, $max] = $timing === AutomationTiming::Within ? AutomationTrigger::CUSTOM_PERCENT : AutomationTrigger::CUSTOM_DAYS;
            $add('timing_value', __('Enter a number from :min to :max.', ['min' => $min, 'max' => $max]));

            return;
        }

        if ($plan->sendSet && $timing->inDays() && ($plan->sendAt === null || ! AutomationPlan::isSendTime($plan->sendAt))) {
            $add('send_at', __('Choose a time.'));
        }
    }
}
