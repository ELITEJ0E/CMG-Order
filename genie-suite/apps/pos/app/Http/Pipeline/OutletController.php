<?php

namespace App\Http\Pipeline;

use App\Http\Api\RespondsWithProblem;
use App\Pipeline\PipelineReads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OutletController
{
    /**
     * Outlets.
     *
     * Every outlet of the Tenant, deactivated ones too (`active: false`), by ID: resources/contracts/pipeline/
     * outlet.schema.json. Read on with `cursor` while `has_more`. The POS keeps no address or phone yet: those are
     * null. `opened_on` is the outlet's first business day, null before it.
     *
     * @response array{outlets: list<array{outlet_id: string, code: string, name: string, address: null, city: null, state: null, postcode: null, country: null, phone: null, timezone: string, opened_on: string|null, closed_on: null, active: bool}>, cursor: string, has_more: bool}
     */
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one this read gave: another resource\'s, or malformed.')]
    public function index(Request $request, PipelineReads $reads): JsonResponse
    {
        $data = $request->validate([
            /** The `cursor` of the page before; none to start. */
            'cursor' => ['sometimes', 'string', 'max:200'],
            /**
             * Outlets per page.
             *
             * @default 100
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.PipelineReads::MAX_LIMIT],
        ]);

        return new JsonResponse($reads->outlets($data['cursor'] ?? null, (int) ($data['limit'] ?? PipelineReads::DEFAULT_LIMIT))->toArray('outlets'));
    }
}
