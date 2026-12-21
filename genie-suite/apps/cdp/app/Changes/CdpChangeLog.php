<?php

namespace App\Changes;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The Change Log (HITL 64) for the CDP's own records: Segments, Campaigns and their Broadcasts, Automations, SMS
 * templates and Results settings. The log is in the Customer API's database (ADR-025), so a change to one of these runs
 * in `together`: its transaction in the CDP's database inside the log's, so the row commits straight after the change
 * and only a failure between the two commits could leave it unlogged.
 */
final readonly class CdpChangeLog
{
    public function __construct(private ChangeLog $log) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function together(Closure $change): mixed
    {
        return $this->log->transaction(fn () => DB::transaction($change));
    }

    /**
     * @param  array{0: string, 1?: int|string|null, 2?: string|null}|null  $subject
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     */
    public function record(int $userId, ChangeArea $area, string $action, ?array $subject, array $changes, ?CarbonInterface $appliesFrom = null): void
    {
        $this->log->record($userId, $area, $action, $subject, $changes, $appliesFrom);
    }

    /**
     * Logs what the model's last save changed, of the fields named.
     *
     * @param  array{0: string, 1: int|string, 2?: string|null}  $subject
     * @param  list<string>  $fields
     * @return bool whether anything was logged
     */
    public function saved(int $userId, ChangeArea $area, string $action, Model $model, array $subject, array $fields): bool
    {
        return $this->log->saved($userId, $area, $action, $model, $subject, $fields) !== null;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function changes(Model $model, array $fields): array
    {
        return $this->log->changes($model, $fields);
    }
}
