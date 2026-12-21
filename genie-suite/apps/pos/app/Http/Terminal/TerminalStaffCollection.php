<?php

namespace App\Http\Terminal;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * An outlet's staff list, under `data`, with an ETag of its content: `If-None-Match` with the same ETag answers 304
 * with no body, so a device syncing often downloads the list only when it changed.
 */
final class TerminalStaffCollection extends ResourceCollection
{
    public $collects = TerminalStaffResource::class;

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setEtag(hash('sha256', (string) $response->getContent()));
        // PIN hashes: for the device that asked, never for a shared cache; and revalidated on every sync.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);
    }
}
