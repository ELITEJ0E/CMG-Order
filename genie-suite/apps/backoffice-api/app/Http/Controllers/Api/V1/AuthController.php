<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Public auth endpoints for the mini program (token-based via Sanctum).
 *
 * This is part of the API security layer: the mini program authenticates here
 * and uses the returned token for subsequent requests. The portal does NOT use
 * this — it has its own session auth and talks to the database directly.
 */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        // TODO: replace with real user lookup once the User model / tenancy is wired.
        // Example shape of what this will do:
        //   $user = User::where('email', $credentials['email'])->first();
        //   if (! $user || ! Hash::check($credentials['password'], $user->password)) { ... }
        //   $token = $user->createToken($credentials['device_name'])->plainTextToken;

        throw ValidationException::withMessages([
            'email' => ['Authentication is not wired up yet. Implement in AuthController::login.'],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()]);
    }
}
