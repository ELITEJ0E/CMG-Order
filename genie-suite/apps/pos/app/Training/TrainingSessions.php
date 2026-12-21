<?php

namespace App\Training;

use App\Http\Api\ApiProblem;
use App\Models\Counter;
use App\Models\Device;
use App\Models\Outlet;
use App\Models\Staff;
use App\Models\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * An outlet's training sessions as the Back Office audits them (B15): who trained, at which counter, on whose approval,
 * when. Practice orders stay on the tablet (B15r), so nothing of what was rung is here. Newest first by a keyset cursor, as the order history's pages (App\Orders\OrderHistory).
 * A revoked device's open session stays open on the record: the list says the device is revoked.
 */
final class TrainingSessions
{
    public const DEFAULT_LIMIT = 50;

    public const MAX_LIMIT = 100;

    /**
     * A page of the outlet's sessions.
     *
     * @param  array{from?: string, to?: string, limit?: int|string, cursor?: string}  $filters
     * @return array{training_sessions: list<array<string, mixed>>, next_cursor: string|null}
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    public function page(Outlet $outlet, array $filters): array
    {
        $limit = (int) ($filters['limit'] ?? self::DEFAULT_LIMIT);
        $after = isset($filters['cursor']) ? self::decodeCursor($filters['cursor']) : null;

        $sessions = TrainingSession::query()
            ->where('outlet_id', $outlet->id)
            ->when(isset($filters['from']), fn (Builder $query) => $query->where('started_at', '>=', CarbonImmutable::parse($filters['from'], $outlet->timezone)->startOfDay()->utc()))
            ->when(isset($filters['to']), fn (Builder $query) => $query->where('started_at', '<', CarbonImmutable::parse($filters['to'], $outlet->timezone)->startOfDay()->addDay()->utc()))
            ->when($after !== null, fn (Builder $query) => $query->whereRaw('(started_at, id) < (?::timestamptz, ?::uuid)', $after))
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $more = $sessions->count() > $limit;
        $sessions = $sessions->take($limit);
        $last = $sessions->last();

        return [
            'training_sessions' => $this->items($sessions),
            'next_cursor' => $more && $last !== null ? self::encodeCursor($last) : null,
        ];
    }

    /**
     * @param  Collection<int, TrainingSession>  $sessions
     * @return list<array<string, mixed>>
     */
    private function items(Collection $sessions): array
    {
        $devices = Device::query()->whereIn('id', $sessions->pluck('device_id')->unique())->get(['id', 'name', 'revoked_at'])->keyBy('id');
        $counters = Counter::query()->whereIn('id', $sessions->pluck('counter_id')->unique())->get(['id', 'number', 'name'])->keyBy('id');
        $names = Staff::query()
            ->whereIn('id', $sessions->flatMap(fn (TrainingSession $session) => [$session->started_by, $session->approved_by, $session->ended_by])->filter()->unique())
            ->pluck('name', 'id');

        return $sessions->map(function (TrainingSession $session) use ($devices, $counters, $names): array {
            $device = $devices[$session->device_id];
            $counter = $counters[$session->counter_id];

            return [
                ...$session->document,
                'device' => ['id' => $device->id, 'name' => $device->name, 'revoked' => $device->revoked_at !== null],
                'counter' => ['id' => $counter->id, 'number' => $counter->number, 'name' => $counter->name],
                'started_by_name' => $names[$session->started_by] ?? null,
                'approved_by_name' => $session->approved_by === null ? null : $names[$session->approved_by] ?? null,
                'ended_by_name' => $session->ended_by === null ? null : $names[$session->ended_by] ?? null,
            ];
        })->values()->all();
    }

    private static function encodeCursor(TrainingSession $session): string
    {
        $key = json_encode([$session->started_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $session->id], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($key), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: string} the last session's started_at and ID
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    private static function decodeCursor(string $cursor): array
    {
        $key = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($key) || count($key) !== 2 || ! is_string($key[0] ?? null) || ! is_string($key[1] ?? null)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $key[0]) !== 1
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $key[1]) !== 1) {
            throw new ApiProblem(422, 'invalid_cursor', 'The cursor is not one a training sessions page gave.');
        }

        return [$key[0], $key[1]];
    }
}
