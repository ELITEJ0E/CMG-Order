<?php

namespace App\Einvoice;

use App\Models\Supplier;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/**
 * An access token for MyInvois (B14a) [LHDN: check]: LHDN's identity service, client credentials with
 * `scope=InvoicingAPI`, about an hour. A supplier with its own client ID and secret signs in as itself; otherwise
 * Genie signs in as intermediary and names the supplier by its TIN (`onbehalfof`). Cached per client and TIN until a
 * minute before it expires. In the pattern of genie/auth's ClientCredentialsToken, not that class: the identity is
 * LHDN's, not the suite's Keycloak.
 */
final class MyInvoisToken
{
    public function __construct(private readonly Factory $http, private readonly Repository $cache) {}

    /** @throws MyInvoisUnavailable */
    public function for(Supplier $supplier): string
    {
        [$clientId, $secret, $onBehalfOf] = $this->credentials($supplier);
        $key = $this->key($supplier);
        $cached = $this->cache->get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $identity = config('myinvois.identity_url');
        if (! is_string($identity) || $identity === '' || $clientId === '' || $secret === '') {
            throw new MyInvoisUnavailable('MyInvois is not configured: no identity service or credentials.');
        }

        try {
            $response = $this->http->asForm()->acceptJson()->timeout((int) config('myinvois.timeout'))
                ->withHeaders($onBehalfOf === null ? [] : ['onbehalfof' => $onBehalfOf])
                ->post(rtrim($identity, '/').'/connect/token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $secret,
                    'scope' => 'InvoicingAPI',
                ]);
        } catch (ConnectionException $exception) {
            throw new MyInvoisUnavailable('LHDN\'s identity service is unreachable.', previous: $exception);
        }

        $token = $response->json('access_token');
        if ($response->status() === 429 || $response->serverError()) {
            throw new MyInvoisUnavailable("LHDN's identity service answered {$response->status()}.", $response->status());
        }
        if (! $response->successful() || ! is_string($token) || $token === '') {
            $error = $response->json('error');

            throw new MyInvoisRefused($response->status() === 400 ? 401 : $response->status(), is_string($error) ? $error : 'token_refused', "LHDN's identity service refused the credentials ({$response->status()}).");
        }

        $expiresIn = (int) ($response->json('expires_in') ?? 3600);
        $this->cache->put($key, $token, max($expiresIn - 60, 1));

        return $token;
    }

    public function forget(Supplier $supplier): void
    {
        $this->cache->forget($this->key($supplier));
    }

    /** @return array{0: string, 1: string, 2: string|null} the client ID, its secret, and the TIN acted for (null for the supplier's own) */
    private function credentials(Supplier $supplier): array
    {
        if (is_string($supplier->client_id) && $supplier->client_id !== '' && is_string($supplier->client_secret) && $supplier->client_secret !== '') {
            return [$supplier->client_id, $supplier->client_secret, null];
        }

        return [(string) config('myinvois.client_id'), (string) config('myinvois.client_secret'), $supplier->tin];
    }

    private function key(Supplier $supplier): string
    {
        [$clientId, , $onBehalfOf] = $this->credentials($supplier);

        return 'myinvois:token:'.sha1($clientId.'|'.($onBehalfOf ?? $supplier->tin));
    }
}
