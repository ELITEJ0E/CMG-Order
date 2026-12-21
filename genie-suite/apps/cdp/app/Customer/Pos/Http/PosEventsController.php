<?php

namespace App\Customer\Pos\Http;

use App\Customer\Pos\AcceptPosEvents;
use App\Customer\Pos\EventResult;
use App\Customer\Pos\Producer;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

/**
 * Genie POS events: what happened to orders at the till (contract §4). The HTTP adapter over AcceptPosEvents, which
 * does the work whatever carries the events (slice 5, D8).
 */
#[Group('Events')]
final class PosEventsController
{
    /**
     * Deliver events
     *
     * A batch of up to 100 events for the Tenant in `Genie-Tenant-Id`. `202` means every `accepted` event is
     * stored and will be processed; a `duplicate` was stored before, so a batch can be sent again safely. A
     * `rejected` event is a bug in Genie POS: sending it again gives the same answer.
     */
    #[Response(202, 'One result per event, in the order sent.', type: "array{results: list<array{index: int, event_id: string|null, status: 'accepted'|'duplicate'|'rejected', code?: 'schema_invalid'|'producer_mismatch'|'tenant_mismatch'|'unsupported_event', errors?: array<string, list<string>>}>}")]
    public function __invoke(AcceptPosEventsRequest $request, AcceptPosEvents $accept): JsonResponse
    {
        $results = $accept->handle($request->events(), Producer::GeniePos);

        return response()->json(['results' => array_map(fn (EventResult $result): array => $result->toArray(), $results)], 202);
    }
}
