<?php

namespace App\Http\Terminal\Sync;

use App\Sync\BatchResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BatchResult
 */
final class BatchResultResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** One per command taken, in order; a `sequence_gap` is the last. */
            'results' => CommandResultResource::collection($this->results),
            /**
             * The sequence number the server expects next from this device.
             *
             * @example 3
             */
            'next_sequence' => $this->nextSequence,
        ];
    }
}
