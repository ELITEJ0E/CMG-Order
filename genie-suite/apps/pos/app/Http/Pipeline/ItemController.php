<?php

namespace App\Http\Pipeline;

use App\Http\Api\RespondsWithProblem;
use App\Pipeline\PipelineReads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ItemController
{
    /**
     * Menu items.
     *
     * Every item of the Tenant's menu, deactivated ones too (`active: false`), by ID: resources/contracts/pipeline/
     * item.schema.json. `price` is the one price at every outlet, in sen; `combo` says the item is a combo. Read on
     * with `cursor` while `has_more`.
     *
     * @response array{items: list<array{item_id: string, code: string, name: string, category_id: string, subcategory: string|null, price: int, size: string|null, station: string|null, combo: bool, active: bool}>, cursor: string, has_more: bool}
     */
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one this read gave: another resource\'s, or malformed.')]
    public function index(Request $request, PipelineReads $reads): JsonResponse
    {
        $data = $request->validate([
            /** The `cursor` of the page before; none to start. */
            'cursor' => ['sometimes', 'string', 'max:200'],
            /**
             * Items per page.
             *
             * @default 100
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.PipelineReads::MAX_LIMIT],
        ]);

        return new JsonResponse($reads->items($data['cursor'] ?? null, (int) ($data['limit'] ?? PipelineReads::DEFAULT_LIMIT))->toArray('items'));
    }
}
