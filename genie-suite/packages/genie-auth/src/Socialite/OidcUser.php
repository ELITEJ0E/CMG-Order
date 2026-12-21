<?php

namespace Genie\Auth\Socialite;

use Laravel\Socialite\Two\User;

final class OidcUser extends User
{
    public ?string $idToken = null;

    /** @var array<string, mixed> */
    public array $accessTokenClaims = [];
}
