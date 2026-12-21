import { test } from 'node:test';
import assert from 'node:assert/strict';
import { generateKeyPairSync, sign } from 'node:crypto';
import { CdpError, cdpClient } from '../src/cdp.js';

const { privateKey, publicKey } = generateKeyPairSync('ec', { namedCurve: 'P-256' });

/** Keycloak and the CDP, answering each request from `answers` by its URL's path, and recording it. */
function fakeFetch(answers) {
    const requests = [];
    const fetch = async (url, init = {}) => {
        const { pathname } = new URL(url);
        requests.push({ pathname, method: init.method ?? 'GET', headers: init.headers ?? {}, body: init.body });
        const [status, body] = answers[pathname] ?? [404, { code: 'not_found' }];
        return new Response(JSON.stringify(body), { status });
    };
    return { fetch, requests };
}

function client(answers) {
    const fake = fakeFetch({
        '/realms/genie/token': [200, { access_token: 'service-token', expires_in: 300 }],
        '/.well-known/jwks.json': [200, { keys: [{ ...publicKey.export({ format: 'jwk' }), kid: 'key-1', alg: 'ES256' }] }],
        ...answers,
    });
    const cdp = cdpClient({ baseUrl: 'http://cdp.test/', tokenUrl: 'http://keycloak.test/realms/genie/token', clientId: 'genie-mini-program', clientSecret: 'secret', tenantId: 3, fetch: fake.fetch });
    return { cdp, requests: fake.requests };
}

function memberToken(claims, kid = 'key-1') {
    const encode = (part) => Buffer.from(JSON.stringify(part)).toString('base64url');
    const signed = `${encode({ alg: 'ES256', kid })}.${encode(claims)}`;
    return `${signed}.${sign('sha256', Buffer.from(signed), { key: privateKey, dsaEncoding: 'ieee-p1363' }).toString('base64url')}`;
}

test('each call names the Tenant, and each POST has its own Idempotency-Key, with one service token for both', async () => {
    const { cdp, requests } = client({ '/api/v1/consumer/members/otp': [201, { challenge_id: 'c' }] });
    await cdp.call('POST', '/members/otp', { body: { phone: '0123456789' }, deviceId: 'device-1' });
    await cdp.call('POST', '/members/otp', { body: { phone: '0123456789' }, deviceId: 'device-1' });

    const [token, first, second] = requests;
    assert.equal(token.pathname, '/realms/genie/token');
    assert.equal(requests.filter((request) => request.pathname === '/realms/genie/token').length, 1);
    assert.equal(first.headers.Authorization, 'Bearer service-token');
    assert.equal(first.headers['Genie-Tenant-Id'], 3);
    assert.equal(first.headers['Genie-Device-Id'], 'device-1');
    assert.notEqual(first.headers['Idempotency-Key'], second.headers['Idempotency-Key']);
});

test('a refusal throws the CDP\'s code, and the record keeps both, without the service token or the whole Member Token', async () => {
    const { cdp } = client({
        '/api/v1/consumer/members/verify': [200, { token: 'a-very-long-member-token-indeed', member: {} }],
        '/api/v1/consumer/points/reservations': [409, { code: 'insufficient_points', detail: 'Not enough points.' }],
    });
    const record = [];
    await cdp.call('POST', '/members/verify', { body: { code: '123456' }, record });
    await assert.rejects(cdp.call('POST', '/points/reservations', { body: { points: 100 }, record }), (error) => error instanceof CdpError && error.status === 409 && error.code === 'insufficient_points');

    assert.equal(record[0].response.token, 'a-very-long-memb…');
    assert.equal(record[0].headers.Authorization, undefined);
    assert.deepEqual([record[1].status, record[1].response.code], [409, 'insufficient_points']);
});

test('a Member Token is checked with the CDP\'s keys, for this client and Tenant', async () => {
    const { cdp } = client({});
    const exp = Math.floor(Date.now() / 1000) + 3600;

    assert.equal((await cdp.checkMemberToken(memberToken({ sub: 'member-1', aud: 'genie-mini-program', tenant_id: 3, exp }))).sub, 'member-1');
    await assert.rejects(cdp.checkMemberToken(memberToken({ sub: 'member-1', aud: 'genie-mobile-app', tenant_id: 3, exp })), /genie-mobile-app/);
    await assert.rejects(cdp.checkMemberToken(memberToken({ sub: 'member-1', aud: 'genie-mini-program', tenant_id: 4, exp })), /Tenant 4/);
    await assert.rejects(cdp.checkMemberToken(memberToken({ sub: 'member-1', aud: 'genie-mini-program', tenant_id: 3, exp: exp - 7200 })), /expired/);
    await assert.rejects(cdp.checkMemberToken(memberToken({ sub: 'member-1', aud: 'genie-mini-program', tenant_id: 3, exp }, 'key-2')), /No key key-2/);

    const tampered = memberToken({ sub: 'member-1', aud: 'genie-mini-program', tenant_id: 3, exp }).split('.');
    tampered[1] = Buffer.from(JSON.stringify({ sub: 'member-2', aud: 'genie-mini-program', tenant_id: 3, exp })).toString('base64url');
    await assert.rejects(cdp.checkMemberToken(tampered.join('.')), /signature/);
});
