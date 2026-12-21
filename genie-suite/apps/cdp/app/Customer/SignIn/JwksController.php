<?php

namespace App\Customer\SignIn;

use Illuminate\Http\JsonResponse;

/**
 * The public keys that check Member Tokens (ADR-030), as a JSON Web Key Set. Public, and cacheable for an hour: a
 * backend checks tokens with them without calling the CDP.
 */
final class JwksController
{
    public function __invoke(MemberTokens $tokens): JsonResponse
    {
        return response()->json($tokens->jwks())->setPublic()->setMaxAge(3600);
    }
}
