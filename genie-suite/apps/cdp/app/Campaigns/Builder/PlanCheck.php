<?php

namespace App\Campaigns\Builder;

use App\Campaigns\CampaignGoal;
use App\Campaigns\Repeat;
use App\Customer\BusinessDay;
use App\Segments\Segment;
use Carbon\CarbonImmutable;

/**
 * What a plan still needs before it can launch (`campaign-builder.html` `errs()`), in the builder's words, by the field
 * that needs it: the builder marks the step that field is on. The server's word wins over the builder's copy.
 */
final readonly class PlanCheck
{
    public function __construct(private MessageCheck $message) {}

    /**
     * @return array<string, string> by field, in step order
     */
    public function problems(CampaignPlan $plan): array
    {
        $problems = [];
        $add = function (string $field, string $message) use (&$problems): void {
            $problems[$field] ??= $message;
        };

        if ($plan->name === '') {
            $add('name', __('Add a campaign name.'));
        }

        $this->goal($plan, $add);

        if ($plan->isSelfPromote()) {
            $this->selfPromote($plan, $add);

            return $problems;
        }

        $segment = $plan->segmentId === null ? null : Segment::query()->active()->find($plan->segmentId);

        if ($segment === null) {
            $add('segment_id', __('Choose a segment.'));
        }

        if ($plan->preferredOutlets() === []) {
            $add('outlets', __('Choose at least one outlet, or switch to All Outlets.'));
        }

        $this->message->problems($plan->message(), $add);
        $this->when($plan, $add);

        return $problems;
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private function goal(CampaignPlan $plan, callable $add): void
    {
        $details = $plan->details;

        if ($plan->goal === CampaignGoal::QuietTime) {
            $from = $details['hours_from'] ?? null;
            $to = $details['hours_to'] ?? null;

            if ($from === null && ($details['dayparts'] ?? []) === []) {
                $add('details.dayparts', __('Pick at least one daypart, or set your own hours.'));
            } elseif ($from !== null && ($to === null || $to <= $from)) {
                $add('details.dayparts', __('The hours end before they start.'));
            }

            if (($details['days'] ?? []) === []) {
                $add('details.days', __('Pick at least one day.'));
            }
        }

        if ($plan->goal === CampaignGoal::OneOutlet && ($details['outlet'] ?? null) === null) {
            $add('details.outlet', __('Choose the outlet.'));
        }

        if ($plan->goal === CampaignGoal::Festive) {
            $festival = $details['festival'] ?? null;

            if (($details['festival_other'] ?? false) === true) {
                if ($festival === null || trim((string) $festival) === '') {
                    $add('details.festival', __('Type the festival name.'));
                } elseif (($details['festival_date'] ?? null) === null) {
                    $add('details.festival_date', __('Add the festival date this year.'));
                }
            } elseif (! in_array($festival, CampaignPlan::FESTIVALS, true)) {
                $add('details.festival', __('Choose the festival.'));
            }
        }
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private function selfPromote(CampaignPlan $plan, callable $add): void
    {
        if ($plan->voucherId === null) {
            $add('voucher_id', __('Choose the voucher you are promoting.'));
        } else {
            $this->message->offerGoesOut($plan->voucherId, $add);
        }

        if ($plan->places === []) {
            $add('places', __('Pick at least one place.'));
        }

        if ($plan->startsOn === null || $plan->endsOn === null) {
            $add('starts_on', __('Add the dates it runs.'));
        } elseif ($plan->endsOn < $plan->startsOn) {
            $add('ends_on', __('The end date is before the start.'));
        } elseif ($plan->endsOn < BusinessDay::today()->toDateString()) {
            $add('ends_on', __('The end date has passed.'));
        }
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private function when(CampaignPlan $plan, callable $add): void
    {
        if ($plan->when === null) {
            $add('when', __('Choose when it goes out.'));

            return;
        }

        if ($plan->when === 'now') {
            return;
        }

        $sendAt = $plan->sendAt();

        if ($sendAt === null) {
            $add('send_on', __('Choose the date and time.'));

            return;
        }

        if (! $sendAt->isFuture()) {
            $add('send_on', __('Choose a time in the future.'));

            return;
        }

        if ($plan->when !== 'repeat') {
            return;
        }

        if ($plan->repeat === null) {
            $add('repeat', __('Choose how often it repeats.'));
        }

        $firstDay = $sendAt->setTimezone(BusinessDay::TIMEZONE);

        if ($plan->endsOn === null) {
            $add('ends_on', __('Add an end date, up to 3 months away.'));
        } elseif ($plan->endsOn < $firstDay->toDateString()) {
            $add('ends_on', __('The end date is before the first send.'));
        } elseif (CarbonImmutable::parse($plan->endsOn, BusinessDay::TIMEZONE)->greaterThan($firstDay->startOfDay()->addDays(Repeat::MOST_DAYS))) {
            $add('ends_on', __('End it within 3 months. To run it longer, duplicate it when it ends.'));
        }
    }
}
