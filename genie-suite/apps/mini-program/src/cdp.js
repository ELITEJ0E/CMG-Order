import { createPublicKey, randomUUID, verify } from 'node:crypto';

/**
 * A client of the CDP's consumer API, as the Mini Program Backend (contract:
 * docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md). It signs in to Keycloak as its service
 * client, names the Tenant on every call, and sends every POST with a new Idempotency-Key, as a refusal is replayed for
 * its key. Each call can be recorded, with the tokens left out, to show what the CDP was sent.
 */
export function cdpClient({ baseUrl, tokenUrl, clientId, clientSecret, tenantId, fetch = globalThis.fetch }) {
    baseUrl = baseUrl.replace(/\/$/, '');
    let serviceToken = null;
    let jwks = null;

    /** Client credentials, kept until a minute before they expire. */
    async function token() {
        if (serviceToken && serviceToken.until > Date.now()) {
            return serviceToken.value;
        }

        const response = await fetch(tokenUrl, {
            method: 'POST',
            body: new URLSearchParams({ grant_type: 'client_credentials', client_id: clientId, client_secret: clientSecret }),
        });
        const body = await response.json();
        if (!response.ok) {
            throw new Error(`Keycloak refused ${clientId}: ${response.status} ${body.error_description ?? body.error ?? ''}`.trim());
        }
        serviceToken = { value: body.access_token, until: Date.now() + (body.expires_in - 60) * 1000 };

        return serviceToken.value;
    }

    /**
     * One consumer API call. `deviceId` goes on the calls that send or check a code; `record` collects the exchange.
     * Throws a CdpError with the CDP's `code` when it refuses.
     */
    async function call(method, path, { body, deviceId, record } = {}) {
        const headers = { Accept: 'application/json', 'Genie-Tenant-Id': tenantId };
        if (body) headers['Content-Type'] = 'application/json';
        if (method === 'POST') headers['Idempotency-Key'] = randomUUID();
        if (deviceId) headers['Genie-Device-Id'] = deviceId;

        const response = await fetch(`${baseUrl}/api/v1/consumer${path}`, {
            method,
            headers: { ...headers, Authorization: `Bearer ${await token()}` },
            body: body && JSON.stringify(body),
        });
        const text = await response.text();
        const payload = text ? JSON.parse(text) : null;
        record?.push({ method, path, headers, body: body ?? null, status: response.status, response: redacted(payload) });

        if (!response.ok) {
            throw new CdpError(response.status, payload);
        }

        return payload;
    }

    /** What the backend does on each request: check the Member Token with the CDP's public keys, not by calling it. */
    async function checkMemberToken(jwt) {
        const [header, payload, signature] = String(jwt).split('.');
        if (!signature) {
            throw new Error('Not a Member Token.');
        }

        const { kid, alg } = JSON.parse(Buffer.from(header, 'base64url'));
        const claims = JSON.parse(Buffer.from(payload, 'base64url'));
        const key = (await publicKey(kid)) ?? (await publicKey(kid, { refresh: true }));
        if (!key) {
            throw new Error(`No key ${kid} at /.well-known/jwks.json.`);
        }

        const signed = verify('sha256', Buffer.from(`${header}.${payload}`), { key, dsaEncoding: 'ieee-p1363' }, Buffer.from(signature, 'base64url'));
        if (alg !== 'ES256' || !signed) throw new Error('The Member Token\'s signature does not check.');
        if (claims.aud !== clientId) throw new Error(`The Member Token is for ${claims.aud}, not ${clientId}.`);
        if (String(claims.tenant_id) !== String(tenantId)) throw new Error(`The Member Token is for Tenant ${claims.tenant_id}.`);
        if (claims.exp * 1000 <= Date.now()) throw new Error('The Member Token has expired.');

        return claims;
    }

    /** The CDP's keys, kept for an hour as it allows, and fetched again for a key not seen yet (a rotation). */
    async function publicKey(kid, { refresh = false } = {}) {
        if (refresh || !jwks || jwks.until < Date.now()) {
            const response = await fetch(`${baseUrl}/.well-known/jwks.json`);
            jwks = { keys: (await response.json()).keys, until: Date.now() + 3600_000 };
        }
        const jwk = jwks.keys.find((candidate) => candidate.kid === kid);

        return jwk ? createPublicKey({ key: jwk, format: 'jwk' }) : null;
    }

    return { baseUrl, clientId, tenantId: String(tenantId), call, checkMemberToken };
}

/** The local stack (bin/dev) as Hungry House, unless the environment says otherwise. */
export function cdpClientFromEnv(env = process.env) {
    return cdpClient({
        baseUrl: env.CDP_URL ?? 'http://localhost:8002',
        tokenUrl: env.KEYCLOAK_TOKEN_URL ?? 'http://localhost:8180/realms/genie/protocol/openid-connect/token',
        clientId: env.CDP_CLIENT_ID ?? 'genie-mini-program',
        clientSecret: env.CDP_CLIENT_SECRET ?? 'dev-genie-mini-program-secret',
        tenantId: env.CDP_TENANT_ID ?? '3',
    });
}

export class CdpError extends Error {
    constructor(status, body) {
        super(body?.detail ?? `The CDP answered ${status}.`);
        this.status = status;
        this.code = body?.code ?? null;
        this.body = body;
    }
}

/** A Member Token is the Member's session: it is shown shortened, never whole. */
function redacted(payload) {
    if (payload && typeof payload.token === 'string') {
        return { ...payload, token: `${payload.token.slice(0, 16)}…` };
    }

    return payload;
}
