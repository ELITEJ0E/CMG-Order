<?php

namespace App\Customer\Members\Imports;

use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Does the next step of a started import, as its Tenant, then queues itself again until the import is done (HITL 60).
 * One step at a time keeps each job inside the queue's 90 seconds however big the file, and a step done twice does
 * its work once, since the import is locked and moved on with it.
 */
final class RunMemberImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 80;

    /** It runs on the Customer API's own queue, whose jobs live in its database (ADR-025). */
    public function __construct(public readonly int $tenantId, public readonly int $importId)
    {
        $this->onConnection(CustomerDatabase::CONNECTION);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(MemberImportRun $run): void
    {
        $more = CurrentTenant::run($this->tenantId, fn (): bool => CustomerDatabase::transaction(function () use ($run): bool {
            $import = MemberImport::query()->lockForUpdate()->find($this->importId);

            return $import !== null && $import->status->isRunning() && $run->step($import);
        }));

        if ($more) {
            dispatch(new self($this->tenantId, $this->importId));
        }
    }

    /**
     * Out of attempts: the import is failed, keeping what it applied, so it can be read in Import History; its file and
     * rows are cleared as for any import that ends. The error stays in the log: its message can hold a row's values
     * (a query's bindings), so staff see a reason without it.
     */
    public function failed(Throwable $exception): void
    {
        CurrentTenant::run($this->tenantId, fn () => CustomerDatabase::transaction(function () use ($exception): void {
            $import = MemberImport::query()->lockForUpdate()->find($this->importId);

            if ($import === null || ! $import->status->isRunning()) {
                return;
            }

            app(MemberImportRun::class)->stop($import, ImportStatus::Failed, __('The import stopped on an error before it finished. The rows imported before it stopped stay imported; import the rest again.'));
            $import->save();

            Log::warning('A Member import failed.', ['tenant_id' => $this->tenantId, 'member_import_id' => $this->importId, 'error' => $exception->getMessage()]);
        }));
    }
}
