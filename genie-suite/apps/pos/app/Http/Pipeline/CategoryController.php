<?php

namespace App\Http\Pipeline;

use App\Http\Api\RespondsWithProblem;
use App\Pipeline\PipelineReads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CategoryController
{
    /**
     * Menu categories.
     *
     * Every category of the Tenant's menu, deactivated ones too (`active: false`), by ID: resources/contracts/pipeline/
     * category.schema.json. Read on with `cursor` while `has_more`.
     *
     * @response array{categories: list<array{category_id: string, code: string, name: string, group: string|null, sort: int, active: bool}>, cursor: string, has_more: bool}
     */
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one this read gave: another resource\'s, or malformed.')]
    public function index(Request $request, PipelineReads $reads): JsonResponse
    {
        $data = $request->validate([
            /** The `cursor` of the page before; none to start. */
            'cursor' => ['sometimes', 'string', 'max:200'],
            /**
             * Categories per page.
             *
             * @default 100
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.PipelineReads::MAX_LIMIT],
        ]);

        return new JsonResponse($reads->categories($data['cursor'] ?? null, (int) ($data['limit'] ?? PipelineReads::DEFAULT_LIMIT))->toArray('categories'));
    }
}
