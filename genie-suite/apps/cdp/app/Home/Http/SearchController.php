<?php

namespace App\Home\Http;

use App\Home\Search;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The top bar's search palette (CDP prototype v1.1 `wireSearch`): the records matching the words, by group, as the
 * palette asks while staff type.
 */
final class SearchController
{
    public function __invoke(Request $request, Search $search): JsonResponse
    {
        $words = $request->query('q');

        return response()->json(['groups' => $search->find(is_string($words) ? $words : '')]);
    }
}
