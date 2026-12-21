<?php

namespace App\Campaigns\Http;

use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Builder\PlanCheck;
use App\Campaigns\CampaignGoal;
use App\Campaigns\Repeat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The builder's plan as staff have it (K5): each field's kind is checked whatever is done with it; launching also
 * asks PlanCheck what is still missing, in the builder's words, as does saving an edit (K6c). Save as Draft keeps what is there, whole or not;
 * Reach and Cost and Send Test read it as it is.
 */
final class SaveCampaignPlanRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(PlanMessageRules::trimmed($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $date = ['nullable', 'date_format:Y-m-d'];

        return [
            ...PlanMessageRules::rules(),
            // Send Test reads the message alone, so the Automation builder's (K8b), which has no goal, shares it.
            'goal' => [Rule::requiredIf(! $this->routeIs('campaigns.build.test')), 'nullable', Rule::enum(CampaignGoal::class)],
            'details' => ['nullable', 'array'],
            'details.dayparts' => ['nullable', 'array'],
            'details.dayparts.*' => [Rule::in(array_keys(CampaignPlan::DAYPARTS))],
            'details.days' => ['nullable', 'array'],
            'details.days.*' => [Rule::in(CampaignPlan::DAYS)],
            'details.hours_from' => ['nullable', 'date_format:H:i'],
            'details.hours_to' => ['nullable', 'date_format:H:i'],
            'details.outlet' => ['nullable', 'string', 'max:60'],
            'details.festival' => ['nullable', 'string', 'max:60'],
            'details.festival_other' => ['nullable', 'boolean'],
            'details.festival_date' => $date,
            'details.festival_last' => $date,
            'details.occasion' => ['nullable', Rule::in(CampaignPlan::OCCASIONS)],
            'segment_id' => ['nullable', 'integer'],
            'when' => ['nullable', Rule::in(['now', 'later', 'repeat'])],
            'send_on' => $date,
            'send_time' => ['nullable', 'date_format:H:i'],
            'repeat' => ['nullable', Rule::enum(Repeat::class)],
            'starts_on' => $date,
            'ends_on' => $date,
            'leave_out_recent' => ['nullable', 'boolean'],
            'places' => ['nullable', 'array'],
            'places.*' => [Rule::in(CampaignPlan::PLACES)],
            'promotion_spend' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            // Send Test: the Test Phones ticked, and any typed for that test only.
            'test_phones' => ['nullable', 'array'],
            'test_phones.*' => ['integer'],
            'test_once' => ['nullable', 'array', 'max:5'],
            'test_once.*' => ['string', 'max:20'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->isLaunch()) {
                return;
            }

            foreach (app(PlanCheck::class)->problems($this->plan()) as $field => $problem) {
                $validator->errors()->add($field, $problem);
            }
        }];
    }

    /**
     * Whether it is launching (Send Now, Schedule or Start Campaign) or saving a launched Campaign's changes (K6c),
     * which both need the plan whole.
     */
    public function isLaunch(): bool
    {
        return $this->routeIs('campaigns.launch', 'campaigns.drafts.launch', 'campaigns.plan.update');
    }

    /**
     * The Test Phones ticked in Send Test.
     *
     * @return list<int>
     */
    public function testPhones(): array
    {
        return array_map(intval(...), array_values((array) $this->input('test_phones', [])));
    }

    /**
     * The phones typed in Send Test for that test only.
     *
     * @return list<string>
     */
    public function testOnce(): array
    {
        return array_values(array_filter((array) $this->input('test_once', []), fn (mixed $phone): bool => is_string($phone) && trim($phone) !== ''));
    }

    /**
     * The plan, once validated.
     */
    public function plan(): CampaignPlan
    {
        return CampaignPlan::fromArray($this->all());
    }
}
