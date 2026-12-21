<?php

namespace App\Customer\Consumer;

use App\Customer\Members\ConsentSource;
use App\Customer\Members\SignUpOrigin;
use Genie\Auth\Tokens\ServiceToken;
use Illuminate\Http\Request;
use LogicException;

/**
 * The backends that call the consumer API, each as its own Keycloak service client (slice 7, D5). Each records its
 * own channel as the source of what the customer does through it (slice 13c, R2): a sign-up, a profile edit, a
 * consent change.
 */
enum ConsumerClient: string
{
    case MiniProgram = 'genie-mini-program';
    case MobileApp = 'genie-mobile-app';

    /**
     * The client that sent the request, which the `consumer-api` group authenticated.
     */
    public static function of(Request $request): self
    {
        return self::from(ServiceToken::current($request)?->clientId ?? throw new LogicException('The consumer API authenticates its client first.'));
    }

    public function signUpOrigin(string $outletId): SignUpOrigin
    {
        return match ($this) {
            self::MiniProgram => SignUpOrigin::miniProgram($outletId),
            self::MobileApp => SignUpOrigin::app($outletId),
        };
    }

    public function consentSource(): ConsentSource
    {
        return match ($this) {
            self::MiniProgram => ConsentSource::MiniProgram,
            self::MobileApp => ConsentSource::App,
        };
    }
}
