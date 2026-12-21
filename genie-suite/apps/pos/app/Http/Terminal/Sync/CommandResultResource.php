<?php

namespace App\Http\Terminal\Sync;

use App\Sync\CommandResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CommandResult
 */
final class CommandResultResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @example 0193b000-0000-7000-8000-00000000c002 */
            'command_id' => $this->commandId,
            /** @example 2 */
            'sequence' => $this->sequence,
            /**
             * `accepted`: applied. `rejected`: not applied, for `code`; it used its sequence number. `duplicate`: sent
             * before, answered as then (`original_status`). `sequence_conflict`: another command has the sequence
             * number. `sequence_gap`: commands before it are missing; the batch stopped here.
             */
            'status' => $this->status,
            /**
             * Why it was not applied: a code of resources/contracts/sync/README.md, `command_id_conflict`,
             * `sequence_conflict` or `sequence_gap`. Null when accepted.
             *
             * @example line_not_found
             */
            'code' => $this->code,
            'message' => $this->message,
            /** For `invalid_command`: each JSON path of the command and what is wrong with it. */
            'problems' => $this->when($this->problems !== [], fn () => $this->problems),
            /** For `duplicate`: what became of the command the first time. */
            'original_status' => $this->when($this->originalStatus !== null, fn () => $this->originalStatus),
        ];
    }
}
