<?php

namespace App\Http\Controllers\AiData;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizeAiDataGrant;
use App\Services\AiData\TenantRoster;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gateway's two masking calls, served by Laravel with the same shapes
 * (ADR-042), so the AI Engine's mask store works unchanged: only its base
 * URL and bearer change. Both answer for the grant's Tenant only.
 */
#[Group('masking', 'What each Mask Token stands for, for the AI Engine\'s mask store. The only routes that carry real names.', weight: 1)]
final class MaskingController extends Controller
{
    public function __construct(private readonly TenantRoster $roster) {}

    /**
     * Every Mask Token of the Tenant, with what it stands for.
     *
     * The one AI route that carries real names.
     *
     * @operationId masking_map
     */
    public function map(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $map = $this->roster->outlets($tenantId) + $this->roster->products($tenantId);

        /**
         * An outlet's token stands for its name, postcode and coordinate; a product's for its name.
         *
         * @body array{tenant_id: int, map: array<string, array{name: string, postcode?: string|null, coordinate?: array{latitude: string, longitude: string}|null}>, tokens: int}
         */
        return response()->json([
            'tenant_id' => $tenantId,
            'map' => (object) $map,
            'tokens' => count($map),
        ]);
    }

    /**
     * The Tenant's count of Mask Tokens.
     *
     * Mask Tokens are computed, so there is nothing to prepare; it answers
     * what the gateway's did, the counts.
     *
     * @operationId masking_prepare
     */
    public function prepare(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $outlets = count($this->roster->outlets($tenantId));
        $products = count($this->roster->products($tenantId));

        return response()->json(['results' => [[
            'tenant_id' => $tenantId,
            'outlets' => $outlets,
            'products' => $products,
            'tokens' => $outlets + $products,
        ]]]);
    }

    /**
     * The grant's Tenant. The mask store sends a `tenant_id` and caches what
     * comes back under it, so one that isn't the grant's is refused rather
     * than ignored: answering it would file this Tenant's names under
     * another's id.
     */
    private function tenant(Request $request): int
    {
        $tenantId = AuthorizeAiDataGrant::grant($request)->tenant_id;

        abort_if(
            $request->has('tenant_id') && (string) $request->input('tenant_id') !== (string) $tenantId,
            Response::HTTP_FORBIDDEN,
            'This grant is for another Tenant.',
        );

        return $tenantId;
    }
}
