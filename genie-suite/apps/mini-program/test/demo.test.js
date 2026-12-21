import { after, beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { createApp } from '../src/app.js';
import { CdpError } from '../src/cdp.js';

const menu = { outlet: 'Suria KLCC', currency: 'MYR', categories: [{ id: 'com', name: 'Combos', items: [{ code: 'COM-001', name: 'Classic Burger Combo', price: 31.9 }] }] };
const silent = { error: () => {} };
const MEMBER_ID = '01a19a2b-954a-71de-8e54-a05a432f5699';

/** Answers like the CDP, and records each call; `refuse` makes the next call to a path refused. */
function fakeCdp() {
    const cdp = {
        baseUrl: 'http://cdp.test',
        clientId: 'genie-mini-program',
        tenantId: '3',
        calls: [],
        refuse: {},
        async call(method, path, { body, deviceId, record } = {}) {
            cdp.calls.push({ method, path, body, deviceId });
            const refusal = cdp.refuse[path];
            const [status, response] = refusal ?? answer(method, path, body);
            record?.push({ method, path, headers: {}, body: body ?? null, status, response });
            if (refusal) throw new CdpError(status, response);
            return response;
        },
        async checkMemberToken(token) {
            if (token !== 'member-token') throw new Error('Not a Member Token.');
            return { sub: MEMBER_ID };
        },
    };
    return cdp;
}

function answer(method, path, body) {
    if (path === '/members/otp') return [201, { challenge_id: 'challenge-1', sent_to: '••• 6789', expires_at: '2026-11-02T03:00:00Z' }];
    if (path === '/members/verify') return [201, { token: 'member-token', token_type: 'Bearer', expires_at: new Date(Date.now() + 86400_000).toISOString(), member: { member_id: MEMBER_ID, first_name: 'Aina', tier: 'Bronze', points_available: 500 } }];
    if (path === '/points/reservations') return [201, { reservation_id: 'reservation-1', points: body.points, discount: body.points, status: 'held' }];
    if (method === 'DELETE') return [200, { reservation_id: 'reservation-1', status: 'released' }];
    if (path === '/events') return [202, { results: [{ index: 0, event_id: body.events[0].event_id, status: 'accepted' }] }];
    throw new Error(`No answer for ${method} ${path}`);
}

let server, base, cdp, cookies;

beforeEach(async () => {
    server?.close();
    cdp = fakeCdp();
    cookies = {};
    server = createServer(createApp({ menu, store: null, cdp, outletId: 'HH-BANGSAR', log: silent }));
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    base = `http://127.0.0.1:${server.address().port}`;
});
after(() => server?.close());

/** A browser: keeps the cookies the demo sets. */
async function call(method, path, body) {
    const response = await fetch(`${base}${path}`, {
        method,
        headers: {
            ...(body && { 'Content-Type': 'application/json' }),
            Cookie: Object.entries(cookies).map(([name, value]) => `${name}=${value}`).join('; '),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    for (const header of response.headers.getSetCookie()) {
        const [pair] = header.split(';');
        const [name, value] = pair.split('=');
        cookies[name] = value;
    }
    return { status: response.status, body: await response.json() };
}

async function signIn() {
    await call('POST', '/api/demo/code', { phone: '012-345 6789' });
    return call('POST', '/api/demo/sign-in', { challenge_id: 'challenge-1', code: '123456', first_name: 'Aina', email: '', consent: { sms: true, whatsapp: false, email: true } });
}

test('signing in sends the code with the browser\'s device, signs the Member up at the outlet, and keeps the token from the page', async () => {
    const code = await call('POST', '/api/demo/code', { phone: '012-345 6789' });
    assert.equal(code.status, 201);
    assert.equal(code.body.challenge.sent_to, '••• 6789');
    assert.deepEqual(code.body.cdp.map((exchange) => `${exchange.method} ${exchange.path} ${exchange.status}`), ['POST /members/otp 201']);

    const signedIn = await call('POST', '/api/demo/sign-in', { challenge_id: 'challenge-1', code: '123456', first_name: 'Aina', email: '', consent: { sms: true, whatsapp: false, email: true } });
    assert.equal(signedIn.status, 200);
    assert.equal(signedIn.body.member.member_id, MEMBER_ID);
    assert.equal(signedIn.body.member.joined, true);
    assert.equal(JSON.stringify(signedIn.body.member).includes('member-token'), false);
    assert.equal(cookies.hh_member, 'member-token');

    const [otp, verify] = cdp.calls;
    assert.ok(otp.deviceId);
    assert.equal(verify.deviceId, otp.deviceId);
    assert.deepEqual(verify.body, { challenge_id: 'challenge-1', code: '123456', outlet_id: 'HH-BANGSAR', consent: { sms: true, whatsapp: false, email: true }, first_name: 'Aina' });

    assert.equal((await call('GET', '/api/demo')).body.member.member_id, MEMBER_ID);
});

test('a wrong code answers with the CDP\'s code, and the call it made', async () => {
    await call('POST', '/api/demo/code', { phone: '012-345 6789' });
    cdp.refuse['/members/verify'] = [422, { code: 'otp_invalid', detail: 'The code is wrong.', attempts_left: 4 }];
    const refused = await call('POST', '/api/demo/sign-in', { challenge_id: 'challenge-1', code: '000000', consent: {} });

    assert.equal(refused.status, 422);
    assert.equal(refused.body.code, 'otp_invalid');
    assert.equal(refused.body.cdp[0].status, 422);
    assert.equal(cookies.hh_member, undefined);
});

test('a paid order holds the points off the menu\'s bill, then completes with what was collected', async () => {
    await signIn();
    const checkout = await call('POST', '/api/demo/orders', { lines: [{ code: 'COM-001', qty: 2 }], points: 300 });

    assert.equal(checkout.status, 201);
    assert.deepEqual([checkout.body.order.bill, checkout.body.order.discount, checkout.body.order.toPay], [6380, 300, 6080]);
    const hold = cdp.calls.at(-1);
    assert.equal(hold.path, '/points/reservations');
    assert.deepEqual({ ...hold.body, order_id: undefined }, { member_id: MEMBER_ID, order_id: undefined, outlet_id: 'HH-BANGSAR', amount_due: 6380, points: 300 });

    const paid = await call('POST', `/api/demo/orders/${checkout.body.order.id}/payment`, { outcome: 'paid' });
    assert.equal(paid.status, 200);
    assert.equal(paid.body.result.status, 'accepted');

    const [event] = cdp.calls.at(-1).body.events;
    assert.equal(event.producer, 'genie-mini-program');
    assert.equal(event.data.pos_order_id, hold.body.order_id);
    assert.equal(event.data.channel, 'mini_program');
    assert.deepEqual(event.data.member, { member_id: MEMBER_ID });
    assert.deepEqual(event.data.totals, { gross: 6380, collected: 6080, currency: 'MYR' });
    assert.deepEqual(event.data.reservations, ['reservation-1']);

    const again = await call('POST', `/api/demo/orders/${checkout.body.order.id}/payment`, { outcome: 'paid' });
    assert.equal(again.status, 404);
});

test('a failed payment releases the points and sends no order', async () => {
    await signIn();
    const checkout = await call('POST', '/api/demo/orders', { lines: [{ code: 'COM-001', qty: 1 }], points: 100 });
    const failed = await call('POST', `/api/demo/orders/${checkout.body.order.id}/payment`, { outcome: 'failed' });

    assert.equal(failed.status, 200);
    assert.deepEqual(cdp.calls.slice(-1).map((made) => `${made.method} ${made.path}`), ['DELETE /points/reservations/reservation-1']);
    assert.equal(cdp.calls.some((made) => made.path === '/events'), false);
});

test('an order without points holds none, and one off the menu is refused', async () => {
    await signIn();
    const checkout = await call('POST', '/api/demo/orders', { lines: [{ code: 'COM-001', qty: 1 }], points: 0 });
    assert.equal(checkout.body.order.toPay, 3190);
    assert.equal(cdp.calls.some((made) => made.path === '/points/reservations'), false);

    assert.equal((await call('POST', '/api/demo/orders', { lines: [{ code: 'NOPE', qty: 1 }] })).status, 422);
});

test('a guest orders as a Walk-in, and spends no points', async () => {
    assert.equal((await call('POST', '/api/demo/orders', { lines: [{ code: 'COM-001', qty: 1 }], points: 100 })).status, 401);

    const checkout = await call('POST', '/api/demo/orders', { lines: [{ code: 'COM-001', qty: 1 }], points: 0 });
    assert.equal(checkout.status, 201);
    const paid = await call('POST', `/api/demo/orders/${checkout.body.order.id}/payment`, { outcome: 'paid' });

    assert.equal(paid.status, 200);
    assert.deepEqual(cdp.calls.map((made) => made.path), ['/events']);
    const [event] = cdp.calls[0].body.events;
    assert.equal(event.data.member, null);
    assert.deepEqual(event.data.reservations, []);
});

test('a Member\'s order cannot be paid by someone else', async () => {
    await signIn();
    const checkout = await call('POST', '/api/demo/orders', { lines: [{ code: 'COM-001', qty: 1 }], points: 0 });
    cookies = {};

    assert.equal((await call('POST', `/api/demo/orders/${checkout.body.order.id}/payment`, { outcome: 'paid' })).status, 404);
});

test('the demo page is served', async () => {
    const page = await fetch(`${base}/demo`);
    assert.match(page.headers.get('content-type'), /text\/html/);
});
