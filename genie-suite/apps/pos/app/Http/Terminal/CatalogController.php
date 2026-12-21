<?php

namespace App\Http\Terminal;

use App\Catalog\TerminalCatalog;
use App\Devices\CurrentDevice;
use App\Http\Terminal\Catalog\CatalogResource;
use Dedoc\Scramble\Attributes\Header;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CatalogController
{
    /**
     * The outlet's catalogue.
     *
     * Everything this device's outlet sells and how: categories, items with their modifier groups and availability,
     * discounts, reasons, the floor plan, the outlet's settings and its staff (as `GET /staff`). Active records only,
     * each list in order. `version` changes exactly when the content does: send it (the `ETag`) in `If-None-Match`
     * to get `304` while nothing has changed. Holds PIN hashes: keep it as safely as `GET /staff`.
     */
    #[HeaderParameter('If-None-Match', 'The `ETag` of the catalogue the device holds.', type: 'string', example: '"9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08"')]
    #[Header('ETag', 'The catalogue\'s `version`, for `If-None-Match`.', type: 'string', required: true)]
    #[Response(200, 'The catalogue.', type: CatalogResource::class)]
    #[Response(304, 'The catalogue has not changed since the `ETag` sent.')]
    public function __invoke(Request $request, CurrentDevice $device, TerminalCatalog $catalog): JsonResponse
    {
        $document = $catalog->of($device->get()->outlet);

        $response = new JsonResponse($document['json'], 200, [], 0, true);
        $response->setEtag($document['version']);
        // PIN hashes: for the device that asked, never for a shared cache; and revalidated on every sync.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
