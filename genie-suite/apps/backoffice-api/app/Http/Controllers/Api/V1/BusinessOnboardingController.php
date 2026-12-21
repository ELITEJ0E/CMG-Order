<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PortalHandoffToken;
use Genie\Shared\Support\Str as GenieStr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Business creation during onboarding, for the authenticated owner.
 *
 * The slug is the public id used in mini program URLs, so it must be globally
 * unique. The landing UI auto-generates it from the name and lets the user edit
 * it, checking uniqueness live via `checkSlug`.
 */
class BusinessOnboardingController extends Controller
{
    /**
     * Suggest a slug from a name and report whether a given slug is available.
     * Public (used while typing), so it only reveals availability, nothing else.
     */
    public function checkSlug(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255'],
        ]);

        $candidate = $validated['slug'] ?? ($validated['name'] ?? '');
        $slug = GenieStr::slug($candidate);

        $available = $slug !== '' && ! Business::where('slug', $slug)->exists();

        return response()->json([
            'data' => ['slug' => $slug, 'available' => $available],
        ]);
    }

    /**
     * Create a business for the authenticated owner and issue a one-time portal
     * handoff token so the landing flow can auto-login the owner into the portal.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('businesses', 'slug'),
            ],
        ]);

        $user = $request->user();

        [$business, $handoff] = DB::transaction(function () use ($user, $validated) {
            $business = Business::create([
                'owner_id' => $user->getKey(),
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'status' => Business::STATUS_ACTIVE,
            ]);

            $handoff = PortalHandoffToken::issueFor($user);

            return [$business, $handoff];
        });

        return response()->json([
            'data' => [
                'business' => [
                    'id' => $business->id,
                    'name' => $business->name,
                    'slug' => $business->slug,
                    'status' => $business->status,
                ],
                // Browser is redirected to the portal with this token to auto-login.
                'portal_handoff_token' => $handoff,
            ],
        ], 201);
    }
}
