<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/**
 * Self-service owner registration from the landing site.
 *
 * Creates an owner account and returns a Sanctum API token (so the landing flow
 * can immediately create a business on the owner's behalf). This account is for
 * the PORTAL, not the mini program.
 */
class RegistrationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'device_name' => ['sometimes', 'string', 'max:255'],
        ]);

        $user = DB::transaction(fn () => User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'], // hashed by cast
        ]));

        // Token the landing flow uses to call create-business as this owner.
        $apiToken = $user->createToken($validated['device_name'] ?? 'onboarding')->plainTextToken;

        return response()->json([
            'data' => [
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
                'api_token' => $apiToken,
            ],
        ], 201);
    }
}
