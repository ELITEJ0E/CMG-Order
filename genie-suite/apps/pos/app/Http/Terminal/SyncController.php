<?php

namespace App\Http\Terminal;

use App\Catalog\TerminalCatalog;
use App\Devices\CurrentDevice;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Http\Terminal\Sync\BatchResultResource;
use App\Http\Terminal\Sync\FeedPageResource;
use App\Sync\ChangeFeed;
use App\Sync\CommandProcessor;
use App\Sync\Cursor;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sync (ADR-050): a device sends its commands up and reads its outlet's changes down.
 */
final class SyncController
{
    /**
     * Send commands.
     *
     * Up to 100 commands from the device's outbox, in sequence order, each as resources/contracts/sync/envelope.schema.json
     * with its payload as `commands/<type>.schema.json`. Each is taken in its own transaction and answered on its own:
     * `accepted`, `rejected` with a code (it still uses its sequence number, and the device takes the record's state from
     * the change feed), `duplicate` (sent before: answered as then), `sequence_conflict`, or `sequence_gap`, which stops
     * the batch. Retry a batch whose answer was lost as it was: no `Idempotency-Key`, as each `command_id` is the key.
     * What a till did that the server's catalogue disagrees with (a price, the bill) is applied and flagged, not refused.
     * Sales and drawer commands filed under a business day already closed are applied and flagged `after_day_close`:
     * the server counts them in a supplementary Z-report of that day, which it issues once the batch is taken.
     */
    #[RespondsWithProblem(422, 'validation_failed', 'The batch is not 1 to 100 commands each with a UUID `command_id` and an integer `sequence`, or they are not in ascending sequence order with distinct IDs.')]
    public function commands(Request $request, CurrentDevice $device, CommandProcessor $processor): BatchResultResource
    {
        $request->validate([
            /**
             * The commands, ascending by `sequence`.
             *
             * @var list<array{command_id: string, sequence: int, type: string, occurred_at: string, staff_id: string, approval: array{staff_id: string, permission: string}|null, payload: array<string, mixed>}>
             */
            'commands' => ['required', 'list', 'min:1', 'max:'.CommandProcessor::MAX_BATCH],
            'commands.*' => ['required', 'array'],
            'commands.*.command_id' => ['required', 'string', 'uuid', 'distinct:ignore_case'],
            'commands.*.sequence' => ['required', 'integer', 'min:1'],
        ]);

        // As sent: the global middleware trim strings and turn empty ones into null, which would change a command.
        $commands = json_decode($request->getContent(), true)['commands'] ?? null;
        if (! is_array($commands) || ! array_is_list($commands)) {
            throw ValidationException::withMessages(['commands' => 'Send the commands as a JSON body.']);
        }
        foreach (array_slice(array_keys($commands), 1) as $index) {
            if ((int) $commands[$index]['sequence'] <= (int) $commands[$index - 1]['sequence']) {
                throw ValidationException::withMessages(["commands.{$index}.sequence" => 'The commands must be in ascending sequence order.']);
            }
        }

        return new BatchResultResource($processor->process($device->get(), $commands));
    }

    /**
     * Read the outlet's changes.
     *
     * Without a cursor, a snapshot of the device's outlet: its open business days and its latest one, its open drawer
     * sessions, clock entries and training sessions, every open and held order and every order still in the kitchen (a
     * round not collected: a paid takeaway being made stays until it is collected), and the cursor they are current
     * to. With one, the changes after it, oldest first, each record's whole document after the change; read on with
     * `next_cursor` while `has_more`. Every answer carries the catalogue's version. A cursor whose changes were pruned
     * (after 14 days away) is `cursor_expired`: send the outbox, then start again without a cursor.
     */
    #[RespondsWithProblem(410, 'cursor_expired', 'The changes after the cursor were pruned: send the outbox, then read a snapshot (no cursor).')]
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one this outlet\'s feed gave.')]
    public function changes(Request $request, CurrentDevice $device, ChangeFeed $feed, TerminalCatalog $catalog): FeedPageResource
    {
        $data = $request->validate([
            /** The `next_cursor` of the last answer; none for a snapshot. */
            'cursor' => ['sometimes', 'string', 'max:200'],
            /**
             * Changes per answer.
             *
             * @default 100
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.ChangeFeed::MAX_LIMIT],
        ]);
        $outlet = $device->get()->outlet;

        if (! isset($data['cursor'])) {
            $page = $feed->snapshot($outlet);
        } else {
            $cursor = Cursor::decode($data['cursor'], $outlet->id)
                ?? throw new ApiProblem(422, 'invalid_cursor', 'The cursor is not one this outlet\'s feed gave.');
            $page = $feed->after($cursor, (int) ($data['limit'] ?? ChangeFeed::DEFAULT_LIMIT))
                ?? throw new ApiProblem(410, 'cursor_expired', 'The changes after the cursor were pruned: send the outbox, then read a snapshot (no cursor).');
        }

        return new FeedPageResource($page, $catalog->of($outlet)['version']);
    }
}
