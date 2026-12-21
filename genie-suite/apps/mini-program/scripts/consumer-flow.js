// Plays the Mini Program Backend against the CDP's consumer API, one order from sign-in to completed
// (contract: docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md §3):
//
//   1. POST /members/otp, then POST /members/verify with the code: the Member Token, checked with the CDP's JWKS
//   2. POST /points/reservations: points off the bill
//   3. the payment, then POST /events with the OrderCompleted, which spends the points and earns new ones
//      (or, with --abandon, the payment fails: DELETE the hold, and send no event)
//   4. with a Test Phone's code, sign in again until the balance shows the order
//
// Usage: node scripts/consumer-flow.js --phone +60123456789 [--code 123456] [--outlet HH-BANGSAR] [--bill 4500]
//        [--points 100] [--first-name Aina] [--abandon]
// Without --code, it asks for the one sent (locally on http://localhost:8002/dev/fake-phone). Defaults reach the local
// stack (bin/dev) as Hungry House; set CDP_URL, KEYCLOAK_TOKEN_URL, CDP_CLIENT_ID, CDP_CLIENT_SECRET and CDP_TENANT_ID
// for another. Earning needs the CDP's queue worker.

import { randomUUID } from 'node:crypto';
import { createInterface } from 'node:readline/promises';
import { parseArgs } from 'node:util';
import { cdpClientFromEnv } from '../src/cdp.js';
import { orderCompleted } from '../src/orders.js';

const cdp = cdpClientFromEnv();

const { values: args } = parseArgs({
    options: {
        phone: { type: 'string' },
        code: { type: 'string', default: process.env.OTP_CODE },
        outlet: { type: 'string', default: 'HH-BANGSAR' },
        bill: { type: 'string', default: '4500' },
        points: { type: 'string', default: '100' },
        'first-name': { type: 'string' },
        device: { type: 'string', default: `consumer-flow-${randomUUID()}` },
        abandon: { type: 'boolean', default: false },
    },
});

/** Each call, logged as it is made. */
async function call(method, path, options = {}) {
    const record = [];
    try {
        return await cdp.call(method, path, { ...options, record });
    } finally {
        for (const exchange of record) console.log(`  ${exchange.method} ${exchange.path} → ${exchange.status}`);
    }
}

function step(title) {
    console.log(`\n▸ ${title}`);
}

function show(value) {
    console.log(JSON.stringify(value, null, 2).replace(/^/gm, '    '));
}

function fail(message) {
    throw new Error(message);
}

async function askForCode(sentTo) {
    const prompt = createInterface({ input: process.stdin, output: process.stdout });
    try {
        return (await prompt.question(`  Code sent to ${sentTo} (locally on ${cdp.baseUrl}/dev/fake-phone): `)).trim();
    } finally {
        prompt.close();
    }
}

async function signIn(code) {
    const challenge = await call('POST', '/members/otp', { body: { phone: args.phone }, deviceId: args.device });
    code ??= await askForCode(challenge.sent_to);
    return call('POST', '/members/verify', {
        body: {
            challenge_id: challenge.challenge_id,
            code,
            outlet_id: args.outlet,
            // The mini program ticks every channel under its privacy notice; email only once one is given (§3.1).
            consent: { sms: true, whatsapp: true, email: false },
            ...(args['first-name'] && { first_name: args['first-name'] }),
        },
        deviceId: args.device,
    });
}

function standing(member) {
    const { tier, points_balance, points_held, points_available } = member;
    return { tier: tier?.name ?? tier, points_balance, points_held, points_available };
}

async function main() {
    if (!args.phone) fail('Give the customer\'s phone: --phone +60123456789');
    const bill = Number(args.bill);
    const points = Number(args.points);
    const orderId = randomUUID();
    console.log(`CDP ${cdp.baseUrl}, Tenant ${cdp.tenantId}, as ${cdp.clientId}; order ${orderId} at ${args.outlet}, RM ${(bill / 100).toFixed(2)}`);

    step('Sign-in: the code, then the Member Token');
    const signedIn = await signIn(args.code);
    const { sub: memberId } = await cdp.checkMemberToken(signedIn.token);
    console.log(`  Member Token checked with the JWKS: member ${memberId}, until ${signedIn.expires_at}`);
    show(standing(signedIn.member));

    let reservation = null;
    step(`Points off the bill: ${points} points`);
    if (points <= 0) {
        console.log('  skipped (--points 0)');
    } else if (signedIn.member.points_available < points) {
        console.log(`  skipped: the Member has ${signedIn.member.points_available} points available`);
    } else {
        reservation = await call('POST', '/points/reservations', { body: { member_id: memberId, order_id: orderId, outlet_id: args.outlet, amount_due: bill, points } });
        show(reservation);
    }

    if (args.abandon) {
        step('The payment failed: release the points, send no event');
        if (reservation) show(await call('DELETE', `/points/reservations/${reservation.reservation_id}`));
        return;
    }

    const order = { id: orderId, outletId: args.outlet, memberId, lines: [{ code: 'MP-SAMPLE', qty: 1, unitPrice: bill }], reservation };
    step(`Paid RM ${((bill - (reservation?.discount ?? 0)) / 100).toFixed(2)}: OrderCompleted`);
    const result = await call('POST', '/events', { body: { events: [orderCompleted(order, { tenantId: cdp.tenantId })] } });
    show(result.results);
    if (result.results[0].status === 'rejected') fail('the CDP rejected the OrderCompleted');

    step('The Member\'s standing after the order');
    if (!args.code) {
        console.log('  Sign in again to see it (pass a Test Phone\'s --code to do it here). The CDP\'s queue worker processes the event.');
        return;
    }
    const before = signedIn.member.points_balance;
    for (let attempt = 1; attempt <= 10; attempt++) {
        const { member } = await signIn(args.code);
        if (member.points_balance !== before || attempt === 10) {
            show(standing(member));
            if (member.points_balance === before) console.log('  unchanged after 20s: is the CDP\'s queue worker running?');
            return;
        }
        await new Promise((resolve) => setTimeout(resolve, 2000));
    }
}

main().catch((error) => {
    console.error(`\n✗ ${error.code ? `${error.status} ${error.code}: ` : ''}${error.message}`);
    process.exitCode = 1;
});
