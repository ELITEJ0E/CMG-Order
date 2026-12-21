<?php

namespace App\Http\Controllers\AiData;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizeAiDataGrant;
use App\Services\AiData\Cards\AiCards;
use App\Services\AiData\OpenApi\DocumentAiCards;
use App\Services\Dashboard\DashboardFilterOptions;
use App\Services\Dashboard\DashboardFilters;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\CacheableGenerator;
use Dedoc\Scramble\Scramble;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

#[Group('document', 'This document, as the grant\'s Tenant reads it.', weight: 2)]
final class OpenApiController extends Controller
{
    /**
     * This document, with the grant's Tenant's channels and order types as enums, and only the cards its plan includes.
     *
     * Scramble's `ai` document (ADR-042, plan stage 3, 6; ADR-026). Its ETag lets the AI Engine read it again only
     * when it changes.
     *
     * @operationId openapi
     */
    public function __invoke(Request $request, CacheableGenerator $generator, AiCards $cards): JsonResponse|Response
    {
        $grant = AuthorizeAiDataGrant::grant($request);
        $tenantId = $grant->tenant_id;
        $values = fn (array $options, string $all): array => array_values(array_filter(
            array_column($options, 'id'),
            fn (string $id): bool => $id !== $all,
        ));

        $body = json_encode(DocumentAiCards::forTenant(
            $generator(Scramble::getGeneratorConfig('ai')),
            channels: $values(DashboardFilterOptions::channels($tenantId), DashboardFilters::ALL_CHANNELS),
            orderTypes: $values(DashboardFilterOptions::orderTypes($tenantId), DashboardFilters::ALL_ORDER_TYPES),
            withoutCards: $cards->outsidePlan($grant->hasCdp()),
        ), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $etag = hash('xxh128', $body);

        if (in_array("\"{$etag}\"", $request->getETags(), true)) {
            return response()->noContent(Response::HTTP_NOT_MODIFIED)->setEtag($etag);
        }

        return JsonResponse::fromJsonString($body)->setEtag($etag);
    }
}
