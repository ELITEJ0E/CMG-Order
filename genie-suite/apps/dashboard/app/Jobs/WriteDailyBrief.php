<?php

namespace App\Jobs;

use App\Models\DailyBriefApiCall;
use App\Services\AiEngine\DailyBriefs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Has the AI Engine write a Tenant's Daily Business Brief (DailyBriefs).
 */
class WriteDailyBrief implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    /**
     * @param  list<string>  $entitlements  the plan the brief's data grant copies (ADR-042)
     */
    public function __construct(public int $callId, public array $entitlements = [])
    {
        $this->onConnection('daily-brief');
        // Outlasts the engine call's own timeout, and stays under the connection's retry_after.
        $this->timeout = (int) config('ai_engine.daily_brief.timeout', 180) + 60;
    }

    public function handle(DailyBriefs $briefs): void
    {
        $call = DailyBriefApiCall::query()->find($this->callId);

        if ($call !== null) {
            $briefs->write($call, $this->entitlements);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $call = DailyBriefApiCall::query()->find($this->callId);

        if ($call !== null) {
            app(DailyBriefs::class)->fail($call, null, 'The brief could not be written.', $exception);
        }
    }
}
