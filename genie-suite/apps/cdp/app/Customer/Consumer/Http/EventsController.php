<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Pos\AcceptPosEvents;
use App\Customer\Pos\EventResult;
use App\Customer\Pos\Http\AcceptPosEventsRequest;
use App\Customer\Pos\Producer;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

/**
 * The Mini Program Backend's events: what happened to its orders once completed (ADR-029). The same POS Events, and
 * the same intake, as Genie POS's, each producer reporting only its own orders. The backend calls it itself; it is not
 * a webhook for a payment gateway or another third party (the user, 2026-11-11).
 */
#[Group('Events', 'The Mini Program Backend calls these itself when one of its orders is completed and paid, refunded or voided: `OrderCompleted`, then `OrderRefunded` or `OrderVoided`, as POS Events. Not a webhook: no payment gateway or other third party calls them, and the CDP calls nothing back.', weight: 7)]
final class EventsController
{
    /**
     * Report orders completed, refunded or voided
     *
     * The Mini Program Backend calls this itself, when one of its orders is completed and paid, refunded or voided.
     * It is not a webhook: a payment gateway's notification goes to the Mini Program Backend, which then calls this.
     * A batch of up to 100 events for the Tenant in `Genie-Tenant-Id`, each with `producer: genie-mini-program`, in the
     * POS contract's envelope and schemas (`events/`). An `OrderCompleted` has `channel: mini_program`, a UUID for its
     * `pos_order_id`, a Member by `member_id` or none, and the points reservations it used. `202` means every
     * `accepted` event is stored and will be processed; a `duplicate` was stored before, so a batch can be sent again
     * safely. A `rejected` event is a bug in the Mini Program Backend: sending it again gives the same answer.
     */
    #[RespondsWithProblem(403, 'events_mini_program_only', 'The caller is not the Mini Program Backend: the mobile app\'s orders come through Genie POS.')]
    #[Response(202, 'One result per event, in the order sent.', type: "array{results: list<array{index: int, event_id: string|null, status: 'accepted'|'duplicate'|'rejected', code?: 'schema_invalid'|'producer_mismatch'|'tenant_mismatch'|'unsupported_event', errors?: array<string, list<string>>}>}")]
    public function __invoke(AcceptPosEventsRequest $request, AcceptPosEvents $accept): JsonResponse
    {
        $results = $accept->handle($request->events(), Producer::MiniProgram);

        return response()->json(['results' => array_map(fn (EventResult $result): array => $result->toArray(), $results)], 202);
    }
}
