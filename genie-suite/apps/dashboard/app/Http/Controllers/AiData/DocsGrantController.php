<?php

namespace App\Http\Controllers\AiData;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\AiData\AiDataGrants;
use App\Support\TenantPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The AI data API docs page's "Get a grant" button: what `ai:grant <tenant> --minutes=1440` does, for the signed-in
 * user's own Tenant and plan, so the AI Engine team can try the cards in Scalar without a shell on the host (ADR-042).
 * Anyone may read the docs on staging, so issuing needs a Dashboard sign-in. Production has neither the docs nor this.
 */
class DocsGrantController extends Controller
{
    public function store(Request $request, AiDataGrants $grants): JsonResponse
    {
        abort_unless(app()->environment(['local', 'staging']), 404);

        $user = $request->user();
        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        $entitlements = TenantPlan::entitlements($request);
        $expiresAt = now()->addMinutes(AiDataGrants::MAX_BY_HAND_MINUTES);

        $token = $grants->issueByHand($tenant->id, $entitlements, $expiresAt, $user->id);

        return response()->json([
            'token' => $token,
            'tenant' => ['id' => $tenant->id, 'name' => $tenant->tenant_name],
            'entitlements' => $entitlements,
            'expires_at' => $expiresAt->toIso8601String(),
        ], 201);
    }

    /**
     * Signs in through the `auth` middleware, which comes back here, then returns to the docs page. The sign-in form
     * is an Inertia page, whose visit follows the redirect here, so the docs page loads as a whole page, not inside
     * Inertia's modal.
     */
    public function signIn(): Response
    {
        abort_unless(app()->environment(['local', 'staging']), 404);

        return Inertia::location(url('/docs/api/ai'));
    }
}
