<?php

namespace App\Http\Admin;

use App\Http\Api\RespondsWithProblem;
use App\Models\Outlet;
use App\Training\TrainingSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An outlet's training sessions (B15), to read: who trained, at which counter, on whose approval, when. Practice
 * orders stay on the tablet (B15r): the server has none to show.
 */
final class TrainingSessionController
{
    /**
     * Training sessions.
     *
     * The outlet's sessions, newest first (started, then ID). Page on with `cursor`: the answer's `next_cursor`, null
     * on the last page. Each is its document (resources/contracts/sync/training-session.schema.json) with its device
     * (revoked or not), counter, and the names of who started, approved and ended it.
     *
     * @response array{training_sessions: list<array{id: string, outlet_id: string, counter_id: string, device_id: string, started_at: string, started_by: string, approved_by: string|null, ended_at: string|null, ended_by: string|null, flags: list<array{code: string, detail: array<string, mixed>, command_id: string}>, changed_at: string, revision: int, device: array{id: string, name: string, revoked: bool}, counter: array{id: string, number: int, name: string}, started_by_name: string|null, approved_by_name: string|null, ended_by_name: string|null}>, next_cursor: string|null}
     */
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one a training sessions page gave.')]
    public function index(Request $request, Outlet $outlet, TrainingSessions $sessions): JsonResponse
    {
        $data = $request->validate([
            /**
             * Only sessions started on or after this date, in the outlet's time zone.
             *
             * @example 2026-12-01
             */
            'from' => ['sometimes', 'date_format:Y-m-d'],
            /**
             * Only sessions started on or before this date, in the outlet's time zone.
             *
             * @example 2026-12-10
             */
            'to' => ['sometimes', 'date_format:Y-m-d'],
            /**
             * Sessions per page.
             *
             * @default 50
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.TrainingSessions::MAX_LIMIT],
            /** The `next_cursor` of the page before. */
            'cursor' => ['sometimes', 'string', 'max:200'],
        ]);

        return new JsonResponse($sessions->page($outlet, $data));
    }
}
