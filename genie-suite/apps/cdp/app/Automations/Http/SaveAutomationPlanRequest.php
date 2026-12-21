<?php

namespace App\Automations\Http;

use App\Automations\Automation;
use App\Automations\AutomationTiming;
use App\Automations\AutomationTrigger;
use App\Automations\Builder\AutomationPlan;
use App\Automations\Builder\AutomationPlanCheck;
use App\Campaigns\Http\PlanMessageRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * An Automation's plan as the builder's automation mode posts it (K8b): each field's kind is checked whatever is done
 * with it; Turn On Automation and Save Changes also ask AutomationPlanCheck what is still missing, in the builder's
 * words. Reach and Cost reads it as it is.
 */
final class SaveAutomationPlanRequest extends FormRequest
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
        return [
            ...PlanMessageRules::rules(),
            'trigger' => ['nullable', Rule::enum(AutomationTrigger::class)],
            'timing' => ['nullable', Rule::enum(AutomationTiming::class)],
            'timing_value' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'send_set' => ['nullable', 'boolean'],
            'send_at' => ['nullable', 'date_format:H:i'],
            'automation' => ['nullable', 'integer'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->routeIs('automations.store', 'automations.update')) {
                return;
            }

            foreach (app(AutomationPlanCheck::class)->problems($this->plan(), $this->editing()) as $field => $problem) {
                $validator->errors()->add($field, $problem);
            }
        }];
    }

    /**
     * The plan, once validated.
     */
    public function plan(): AutomationPlan
    {
        return AutomationPlan::fromArray($this->all());
    }

    /**
     * The Automation being changed: the route's on Save Changes, or the one Reach and Cost names.
     */
    public function editing(): ?Automation
    {
        $routed = $this->route('automation');

        if ($routed instanceof Automation) {
            return $routed;
        }

        return $this->filled('automation') ? Automation::query()->find($this->integer('automation')) : null;
    }
}
