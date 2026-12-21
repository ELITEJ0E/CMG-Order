<?php

namespace App\Services\AiEngine;

use App\Jobs\WriteDailyBrief;
use App\Models\DailyBriefApiCall;
use App\Services\AiData\AiDataGrants;
use App\Services\Dashboard\BusinessDay;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks the AI Engine to write a Tenant's Daily Business Brief: request() starts
 * it on the queue (the engine takes about a minute), write() makes the call
 * and saves what comes back through DailyBriefRecorder.
 */
class DailyBriefs
{
    /** A brief still being written after this long is taken as lost. */
    private const WRITING_FOR_MINUTES = 5;

    public function __construct(
        private readonly DailyBriefRecorder $recorder,
        private readonly AiEngineBearer $bearer,
        private readonly MartQuery $martQuery,
        private readonly AiDataGrants $grants,
    ) {}

    /**
     * Starts a brief for the Tenant, written from `$closingDate`'s trading (by
     * default its last trading day), or returns the one already being written.
     *
     * @param  list<string>  $entitlements  the plan its data grant copies: the operator's, from Generate (ADR-042)
     */
    public function request(
        int $tenantId,
        ?string $closingDate = null,
        string $triggerType = DailyBriefApiCall::TRIGGER_MANUAL,
        array $entitlements = [],
    ): DailyBriefApiCall {
        $writing = $this->writing($tenantId);

        if ($writing !== null) {
            return $writing;
        }

        $closingDate ??= $this->closingDate($tenantId);
        $call = $this->recorder->start($tenantId, $closingDate, ['closing_date' => $closingDate], $triggerType);

        WriteDailyBrief::dispatch($call->id, $entitlements);

        return $call;
    }

    /**
     * The Tenant's brief being written now, if any.
     */
    public function writing(int $tenantId): ?DailyBriefApiCall
    {
        return DailyBriefApiCall::query()
            ->where('tenant_id', $tenantId)
            ->whereNull('completed_at')
            ->where('started_at', '>=', now()->subMinutes(self::WRITING_FOR_MINUTES))
            ->latest('id')
            ->first();
    }

    /**
     * The Tenant's last call, when it failed and no brief has been written since.
     */
    public function lastFailure(int $tenantId): ?DailyBriefApiCall
    {
        $last = DailyBriefApiCall::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('completed_at')
            ->latest('id')
            ->first();

        return $last !== null && ! $last->success ? $last : null;
    }

    /**
     * Calls the engine and records the reply. Never throws: a failure is
     * recorded on the call. The call carries a data grant for the Tenant, with
     * no operator, while it runs (AiDataGrants::during).
     *
     * @param  list<string>  $entitlements  the plan the grant copies
     */
    public function write(DailyBriefApiCall $call, array $entitlements = []): void
    {
        if ($call->completed_at !== null) {
            return;
        }

        $url = rtrim((string) config('ai_engine.base_url'), '/').'/'.ltrim((string) config('ai_engine.daily_brief.path'), '/');
        $timeout = (int) config('ai_engine.daily_brief.timeout', 180);

        try {
            $response = $this->grants->during(
                $call,
                $call->tenant_id,
                null,
                $entitlements,
                $timeout,
                fn (?string $dataGrant) => Http::timeout($timeout)
                    ->withToken($this->bearer->mint(new DashboardFilters(tenantId: $call->tenant_id)))
                    ->acceptJson()
                    ->post($url, $dataGrant !== null ? [...$call->request_payload, 'data_grant' => $dataGrant] : $call->request_payload),
            );
        } catch (ConnectionException $exception) {
            $this->fail($call, null, 'Unable to reach the AI Engine.', $exception);

            return;
        } catch (Throwable $exception) {
            $this->fail($call, null, 'The brief could not be requested.', $exception);

            return;
        }

        $payload = $response->json();

        if ($response->failed()) {
            $detail = is_array($payload) && is_string($payload['detail'] ?? null) ? $payload['detail'] : null;

            $this->recorder->finish(
                $call,
                false,
                $response->status(),
                $detail ?? "The AI Engine returned HTTP {$response->status()}.",
                is_array($payload) ? $payload : null,
            );

            return;
        }

        $this->recorder->finish($call, true, $response->status(), payload: is_array($payload) ? $payload : null);
    }

    /**
     * Records a call that ended without a reply (the job's own failure too).
     */
    public function fail(DailyBriefApiCall $call, ?int $statusCode, string $message, ?Throwable $exception = null): void
    {
        if ($exception !== null) {
            Log::warning('Daily brief request failed', ['call_id' => $call->id, 'message' => $exception->getMessage()]);
        }

        if ($call->refresh()->completed_at === null) {
            $this->recorder->finish($call, false, $statusCode, $message);
        }
    }

    /**
     * The brief is written from yesterday's trading; when the Tenant's data
     * stops earlier, from its last trading day instead.
     */
    private function closingDate(int $tenantId): string
    {
        $yesterday = BusinessDay::today()->subDay();
        $lastDay = $this->martQuery
            ->builder(Mart::HourlySales, new DashboardFilters(tenantId: $tenantId), DateWindow::open())
            ->max('business_date');

        if (! is_string($lastDay) || $lastDay === '') {
            return $yesterday->toDateString();
        }

        return Carbon::parse($lastDay)->min($yesterday)->toDateString();
    }
}
