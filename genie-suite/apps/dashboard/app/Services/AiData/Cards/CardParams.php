<?php

namespace App\Services\AiData\Cards;

use App\Data\Cards\CardKind;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A card's own parameters, beside the global filters: `detail` on a KPI
 * card (its series left out or put in), `limit` on a card with a table's
 * rows. A card takes only its own; any other key is refused by name.
 */
final class CardParams
{
    public const DETAILS = ['summary', 'series'];

    public const DEFAULT_LIMIT = 25;

    public const MAX_LIMIT = 500;

    private function __construct(
        public readonly ?string $detail,
        public readonly ?int $limit,
    ) {}

    /**
     * The parameters a card takes: `detail` for a KPI card, `limit` for one
     * whose figures hold rows.
     *
     * @return list<'detail'|'limit'>
     */
    public static function takenBy(CardKind $kind, bool $hasRows): array
    {
        return array_values(array_filter([
            $kind === CardKind::Kpi ? 'detail' : null,
            $hasRows ? 'limit' : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $input  the card's parameters only
     * @param  list<string>  $allowed  besides the card's own, keys taken elsewhere (the filters on a GET)
     *
     * @throws ValidationException
     */
    public static function from(array $input, CardKind $kind, bool $hasRows, array $allowed = []): self
    {
        $takes = self::takenBy($kind, $hasRows);
        $unknown = array_diff(array_keys($input), $takes, $allowed);

        if ($unknown !== []) {
            $known = [...$allowed, ...$takes];

            throw ValidationException::withMessages(array_fill_keys(
                array_values($unknown),
                'This card takes no such parameter. It takes: '.implode(', ', $known).'.',
            ));
        }

        $valid = Validator::make($input, [
            'detail' => ['nullable', Rule::in(self::DETAILS)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
        ], [
            'detail.in' => 'The detail must be one of: '.implode(', ', self::DETAILS).'.',
            'limit.*' => 'The limit must be a whole number from 1 to '.self::MAX_LIMIT.'.',
        ])->validate();

        return new self(
            detail: in_array('detail', $takes, true) ? ($valid['detail'] ?? 'summary') : null,
            limit: in_array('limit', $takes, true) ? (int) ($valid['limit'] ?? self::DEFAULT_LIMIT) : null,
        );
    }

    /** Whether the card's series go in: always but on a KPI card with `detail=summary`. */
    public function series(): bool
    {
        return $this->detail !== 'summary';
    }

    /** @return array<string, string|int> as applied */
    public function toArray(): array
    {
        return array_filter(['detail' => $this->detail, 'limit' => $this->limit], fn (mixed $value): bool => $value !== null);
    }
}
