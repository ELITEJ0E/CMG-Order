import { after, before, beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createApp } from '../src/app.js';
import { memberStore } from '../src/members.js';
import { WalletWalletError } from '../src/walletwallet.js';

const menu = { outlet: 'Suria KLCC', currency: 'MYR', categories: [] };
const silent = { error: () => {} };

/** Records every call; `fail` makes the next call throw like WalletWallet would. */
function fakeWallet() {
    const wallet = {
        calls: [],
        fail: null,
        async createPass(body) {
            wallet.calls.push(['create', body]);
            if (wallet.fail) throw wallet.fail;
            return { serialNumber: 'serial-1', shareUrl: 'https://pass.walletwallet.dev/p/serial-1', googleSaveUrl: 'https://pay.google.com/gp/v/save/jwt' };
        },
        async updatePass(serial, body) {
            wallet.calls.push(['update', serial, body]);
            if (wallet.fail) throw wallet.fail;
            return { serialNumber: serial, notifiedDevices: 1, unchanged: false };
        },
    };
    return wallet;
}

let dir, server, base, wallet;

function start(options) {
    server = createServer(createApp({ menu, store: memberStore(join(dir, `members-${Date.now()}.json`)), log: silent, ...options }));
    return new Promise((resolve) => server.listen(0, '127.0.0.1', () => {
        base = `http://127.0.0.1:${server.address().port}`;
        resolve();
    }));
}

async function call(method, path, body) {
    const response = await fetch(`${base}${path}`, {
        method,
        headers: body ? { 'Content-Type': 'application/json' } : {},
        body: body ? JSON.stringify(body) : undefined,
    });
    return { status: response.status, body: await response.json() };
}

before(() => { dir = mkdtempSync(join(tmpdir(), 'mini-program-')); });
after(() => rmSync(dir, { recursive: true, force: true }));
beforeEach(async () => {
    server?.close();
    wallet = fakeWallet();
    await start({ wallet });
});
after(() => server?.close());

test('joining issues one wallet card, and joining again returns the same Member', async () => {
    const joined = await call('POST', '/api/members', { phone: '012-345 6789' });

    assert.equal(joined.status, 201);
    assert.equal(joined.body.number, 'HH000001');
    assert.deepEqual(joined.body.wallet, { appleUrl: 'https://pass.walletwallet.dev/p/serial-1', googleUrl: 'https://pay.google.com/gp/v/save/jwt' });

    const again = await call('POST', '/api/members', { phone: '+60 12-345 6789' });
    assert.equal(again.status, 200);
    assert.equal(again.body.number, 'HH000001');
    assert.equal(wallet.calls.length, 1);
});

test('a landline is refused', async () => {
    const response = await call('POST', '/api/members', { phone: '03-1234 5678' });

    assert.equal(response.status, 422);
});

test('an order earns points and pushes the whole pass with the new balance', async () => {
    await call('POST', '/api/members', { phone: '0123456789' });
    const order = await call('POST', '/api/staff/members/HH000001/orders', { amount: 520 });

    assert.equal(order.status, 200);
    assert.equal(order.body.earned, 520);
    assert.equal(order.body.member.tier, 'Silver');
    assert.deepEqual(order.body.push, { pushed: true, notifiedDevices: 1 });

    const [kind, serial, body] = wallet.calls.at(-1);
    assert.equal(kind, 'update');
    assert.equal(serial, 'serial-1');
    assert.equal(body.headerFields[0].value, '520');
    assert.equal(body.primaryFields[0].value, 'Silver');
});

test('a failed push keeps the points and says why', async () => {
    await call('POST', '/api/members', { phone: '0123456789' });
    wallet.fail = new WalletWalletError(403, 'Live updates are a Pro feature');
    const order = await call('POST', '/api/staff/members/HH000001/orders', { amount: 10 });

    assert.equal(order.body.member.points, 10);
    assert.equal(order.body.push.pushed, false);
    assert.match(order.body.push.reason, /Pro feature/);
});

test('a failed issue still joins the Member, and joining again retries', async () => {
    wallet.fail = new WalletWalletError(500, 'boom');
    const first = await call('POST', '/api/members', { phone: '0123456789' });

    assert.equal(first.status, 201);
    assert.equal(first.body.wallet, null);
    assert.ok(first.body.walletError);

    wallet.fail = null;
    const retry = await call('POST', '/api/members', { phone: '0123456789' });
    assert.ok(retry.body.wallet);
});

test('without an API key, Members join with no wallet card', async () => {
    server.close();
    await start({ wallet: null });
    const joined = await call('POST', '/api/members', { phone: '0123456789' });

    assert.equal(joined.body.wallet, null);
    assert.equal(joined.body.walletConfigured, false);
    assert.equal(joined.body.walletError, null);
});

test('staff see masked phones', async () => {
    await call('POST', '/api/members', { phone: '0123456789' });
    const list = await call('GET', '/api/staff/members');

    assert.equal(list.body[0].phone, '+60 12-*** 6789');
});

test('the menu page and API are served', async () => {
    const page = await fetch(`${base}/`);
    assert.match(page.headers.get('content-type'), /text\/html/);

    const api = await call('GET', '/api/menu');
    assert.equal(api.body.outlet, 'Suria KLCC');

    assert.equal((await call('GET', '/../server.js')).status, 404);
});
