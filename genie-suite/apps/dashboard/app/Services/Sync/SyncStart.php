<?php

namespace App\Services\Sync;

use App\Models\PipelineRun;

final readonly class SyncStart
{
    public function __construct(
        public PipelineRun $run,
        // false when the Tenant already had a Sync queued or running, and $run is that one.
        public bool $started,
    ) {}
}
