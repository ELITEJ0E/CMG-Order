<?php

namespace App\Customer\Changes;

use App\Customer\CustomerDatabase;
use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use JsonSerializable;

/**
 * Writes the CDP's change log (HITL 64): one row for each staff action on settings and offers, with the record it was
 * done to (its kind, key and name as it was) and each field's value before and after. Values are kept as the record
 * holds them (sen, codes, dates); the Change Log page words them.
 *
 * A record in the Customer API's database is changed and logged in one transaction. The CDP's own records (Segments,
 * Campaigns, Automations, SMS templates) log through CdpChangeLog, which keeps the log's database out of their code.
 */
final class ChangeLog
{
    /**
     * @param  string  $action  what was done, a code the Change Log page words, e.g. `voucher.pause`
     * @param  array{0: string, 1?: int|string|null, 2?: string|null}|null  $subject  the record: its kind, key and name;
     *                                                                                a Tenant's settings have no key
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes  each field's value before and after; before is null
     *                                                             for something new
     */
    public function record(int $userId, ChangeArea $area, string $action, ?array $subject, array $changes, ?CarbonInterface $appliesFrom = null): ChangeLogEntry
    {
        return ChangeLogEntry::query()->create([
            'user_id' => $userId,
            'area' => $area,
            'action' => $action,
            'subject_type' => $subject[0] ?? null,
            'subject_id' => isset($subject[1]) ? (string) $subject[1] : null,
            'subject_name' => isset($subject[2]) ? mb_substr($subject[2], 0, 200) : null,
            'details' => collect($changes)->map(fn (array $values, string $field): array => [
                'field' => $field,
                'before' => self::plain($values[0]),
                'after' => self::plain($values[1]),
            ])->values()->all(),
            'applies_from' => $appliesFrom?->toDateString(),
            'recorded_at' => now(),
        ]);
    }

    /**
     * Logs what the model's last save changed, of the fields named: all of them as new when it was just created.
     * Nothing is logged when none of them changed.
     *
     * @param  array{0: string, 1: int|string, 2?: string|null}  $subject
     * @param  list<string>  $fields  the fields staff set, by their attribute names
     */
    public function saved(int $userId, ChangeArea $area, string $action, Model $model, array $subject, array $fields, ?CarbonInterface $appliesFrom = null): ?ChangeLogEntry
    {
        $changes = $this->changes($model, $fields);

        return $changes === [] ? null : $this->record($userId, $area, $action, $subject, $changes, $appliesFrom);
    }

    /**
     * What the model's last save changed, of the fields named, each before and after: all of them as new when it was
     * just created, leaving out those it has no value for.
     *
     * @param  list<string>  $fields
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function changes(Model $model, array $fields): array
    {
        $changes = [];

        foreach ($fields as $field) {
            if ($model->wasRecentlyCreated) {
                $after = $model->getAttribute($field);

                if ($after !== null && $after !== [] && $after !== '') {
                    $changes[$field] = [null, $after];
                }
            } elseif ($model->wasChanged($field)) {
                $changes[$field] = [self::previous($model, $field), $model->getAttribute($field)];
            }
        }

        return $changes;
    }

    /**
     * Runs a change with its log row in one transaction on the log's database; a change to the CDP's own records
     * opens its own inside it (CdpChangeLog::together).
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function transaction(Closure $change): mixed
    {
        return CustomerDatabase::transaction($change);
    }

    /**
     * The field's value before the last save, cast as the model casts it.
     */
    private static function previous(Model $model, string $field): mixed
    {
        $copy = (clone $model)->setRawAttributes($model->getPrevious() + $model->getAttributes());

        return $copy->getAttribute($field);
    }

    /**
     * A value as JSON keeps it: an enum's value, a date's ISO form.
     */
    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof CarbonInterface => $value->format($value->format('His') === '000000' ? 'Y-m-d' : DATE_ATOM),
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            $value instanceof JsonSerializable => $value->jsonSerialize(),
            $value instanceof Arrayable => $value->toArray(),
            default => $value,
        };
    }
}
