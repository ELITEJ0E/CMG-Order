<?php

namespace App\Analytics;

use App\Segments\Rules;
use App\Segments\Segment;

/**
 * A stage, a Rhythm, a tier or a mix of them, as a Segment's rules (slice 12, D10, A3): what *Save as Segment* fills
 * the builder with. When a Segment that is not archived already has those rules in its latest version, the action
 * opens it instead, so *Lapsing* opens the Prebuilt Segment. A tier is its code; a Member with no tier recorded is at
 * the lowest, as the tier fact counts them.
 */
final class BucketRules
{
    /** @var array<int, Rules>|null by Segment ID, Prebuilt Segments first */
    private ?array $segments = null;

    /**
     * None of them is every Member: no lines.
     */
    public static function rules(?Stage $stage = null, ?Rhythm $rhythm = null, ?string $tier = null): Rules
    {
        $lines = [];

        if ($stage !== null) {
            $lines[] = ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => [$stage->value]];
        }

        if ($rhythm !== null) {
            $lines[] = $rhythm->rule();
        }

        if ($tier !== null) {
            $lines[] = ['fact' => 'tier', 'operator' => 'in', 'value' => [$tier]];
        }

        return Rules::parse(['all' => $lines]);
    }

    /**
     * The name the builder suggests, such as *Lapsing · Weekly* or *Gold*.
     */
    public static function name(?Stage $stage = null, ?Rhythm $rhythm = null, ?string $tierName = null): string
    {
        return implode(' · ', array_filter([$stage?->label(), $rhythm?->label(), $tierName]));
    }

    /**
     * Where the action goes: the Segment with these rules, or the builder filled in with them.
     *
     * @return array{href: string, existing: bool}
     */
    public function link(?Stage $stage = null, ?Rhythm $rhythm = null, ?string $tier = null): array
    {
        $id = $this->segment($stage, $rhythm, $tier);

        return $id === null
            ? ['href' => route('segments.create', array_filter(['stage' => $stage?->value, 'rhythm' => $rhythm?->value, 'tier' => $tier]), false), 'existing' => false]
            : ['href' => route('segments.show', $id, false), 'existing' => true];
    }

    /**
     * The Segment, not archived, whose latest version has these rules, Prebuilt first: *Lapsing* is the Prebuilt
     * Segment's. Null when there is none.
     */
    public function segment(?Stage $stage = null, ?Rhythm $rhythm = null, ?string $tier = null): ?int
    {
        $rules = self::rules($stage, $rhythm, $tier);

        foreach ($this->segments() as $id => $theirs) {
            if ($theirs->equals($rules)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @return array<int, Rules>
     */
    private function segments(): array
    {
        return $this->segments ??= Segment::query()
            ->active()
            ->with('latestVersion')
            ->orderByRaw('prebuilt_key is null')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Segment $segment): array => [$segment->id => $segment->latestVersion->rules()])
            ->all();
    }
}
