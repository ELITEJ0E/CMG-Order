<?php

namespace App\Segments\Http;

use App\Segments\InvalidRules;
use App\Segments\Rules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A request with a Segment's rules in `rules`. Each wrong part is an error under its path (`rules.all.1.any.0.value`),
 * so the builder shows it on its line, both when saving and when previewing.
 *
 * @mixin FormRequest
 */
trait TakesRules
{
    private ?Rules $parsedRules = null;

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            try {
                $this->parsedRules = Rules::parse($this->input('rules'));
            } catch (InvalidRules $invalid) {
                foreach ($invalid->errors as $path => $message) {
                    $validator->errors()->add("rules.{$path}", $message);
                }

                return;
            }

            if ($this->parsedRules->lines === [] && ! $this->allowsNoConditions()) {
                $validator->errors()->add('rules.all', __('Add at least one condition.'));
            }
        }];
    }

    /**
     * Whether rules with no lines (every Member) are accepted. A preview takes them; a saved Segment does not (HITL 24).
     */
    protected function allowsNoConditions(): bool
    {
        return true;
    }

    public function segmentRules(): Rules
    {
        return $this->parsedRules ?? Rules::parse($this->input('rules'));
    }
}
