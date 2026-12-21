import { randomUUID } from 'node:crypto';
import { CdpError } from './cdp.js';
import { billOf, orderCompleted } from './orders.js';

const MEMBER_COOKIE = 'hh_member';
const DEVICE_COOKIE = 'hh_device';

/**
 * The demo's backend: the routes /demo calls, as the Mini Program Backend calls the CDP (consumer contract §1). The
 * phone never sees the service token or the Member Token, which is kept in an HttpOnly cookie and checked on each
 * request. Every answer carries `cdp`, the calls it made to the CDP, so the page can show what the CDP was sent.
 *
 * Orders waiting for their payment, and each Member as of their Sign-in, are kept in memory: a restart signs everyone
 * out of the demo, not out of the CDP.
 */
export function demoRoutes({ cdp, menu, outletId, log = console }) {
    const items = new Map(menu.categories.flatMap((category) => category.items.map((item) => [item.code, item])));
    const members = new Map();
    const orders = new Map();

    /** Runs a route with a record of its CDP calls, and answers a refusal with the CDP's own code. */
    function route(handler) {
        return async (request) => {
            const record = [];
            try {
                const [status, payload, headers] = await handler({ ...request, record });
                return [status, { ...payload, cdp: record }, headers];
            } catch (error) {
                if (error instanceof CdpError) {
                    return [error.status, { message: error.message, code: error.code, cdp: record }];
                }
                log.error(error);
                return [502, { message: `The CDP could not be reached: ${error.message}`, cdp: record }];
            }
        };
    }

    async function signedIn(cookies) {
        try {
            const { sub } = await cdp.checkMemberToken(cookies[MEMBER_COOKIE]);
            return members.get(sub) ?? null;
        } catch {
            return null;
        }
    }

    const notSignedIn = [401, { message: 'Sign in to spend points.' }];

    return {
        'GET /api/demo': route(async ({ cookies }) => [200, {
            cdpUrl: cdp.baseUrl,
            tenantId: cdp.tenantId,
            clientId: cdp.clientId,
            outletId,
            member: await signedIn(cookies),
        }]),

        // Sign-in, step 1: the CDP sends the phone a code. The device ID is this browser's, for the CDP's limits.
        'POST /api/demo/code': route(async ({ body, cookies, record }) => {
            const deviceId = cookies[DEVICE_COOKIE] ?? randomUUID();
            const challenge = await cdp.call('POST', '/members/otp', { body: { phone: body.phone }, deviceId, record });

            return [201, { challenge }, { 'Set-Cookie': cookie(DEVICE_COOKIE, deviceId, 365 * 86400) }];
        }),

        // Sign-in, step 2: the code. A phone that is no Member's yet is signed up, with the name, email and consent.
        'POST /api/demo/sign-in': route(async ({ body, cookies, record }) => {
            const signIn = await cdp.call('POST', '/members/verify', {
                body: {
                    challenge_id: body.challenge_id,
                    code: body.code,
                    outlet_id: outletId,
                    consent: { sms: Boolean(body.consent?.sms), whatsapp: Boolean(body.consent?.whatsapp), email: Boolean(body.consent?.email) },
                    ...(body.first_name && { first_name: body.first_name }),
                    ...(body.email && { email: body.email }),
                },
                deviceId: cookies[DEVICE_COOKIE],
                record,
            });
            const { sub } = await cdp.checkMemberToken(signIn.token);
            const member = { ...signIn.member, member_id: sub, joined: record.at(-1).status === 201, signed_in_at: new Date().toISOString() };
            members.set(sub, member);
            const maxAge = Math.max(0, Math.floor((Date.parse(signIn.expires_at) - Date.now()) / 1000));

            return [200, { member }, { 'Set-Cookie': cookie(MEMBER_COOKIE, signIn.token, maxAge) }];
        }),

        'POST /api/demo/sign-out': route(async () => [200, {}, { 'Set-Cookie': cookie(MEMBER_COOKIE, '', 0) }]),

        // Checkout: the bill is the backend's, from its own menu. Points a signed-in Member spends are held off it. A
        // guest's order is a Walk-in's: the CDP takes no phone on a mini program order, only a Member signed in with a
        // code (contract §3.4).
        'POST /api/demo/orders': route(async ({ body, cookies, record }) => {
            const member = await signedIn(cookies);
            const points = Number(body.points) || 0;
            if (points > 0 && !member) return notSignedIn;

            const lines = (body.lines ?? []).map(({ code, qty }) => {
                const item = items.get(code);
                return item && Number.isInteger(qty) && qty > 0 ? { code, name: item.name, qty, unitPrice: Math.round(item.price * 100) } : null;
            });
            if (lines.length === 0 || lines.includes(null)) {
                return [422, { message: 'Add something from the menu.' }];
            }

            const order = { id: randomUUID(), outletId, memberId: member?.member_id ?? null, lines, reservation: null };
            if (points > 0) {
                order.reservation = await cdp.call('POST', '/points/reservations', {
                    body: { member_id: member.member_id, order_id: order.id, outlet_id: outletId, amount_due: billOf(lines), points },
                    record,
                });
            }
            orders.set(order.id, order);

            return [201, { order: orderView(order) }];
        }),

        // The payment gateway's answer. Paid: the order is completed, which spends the points and earns new ones.
        // Failed: the points go back to the Member, and the CDP hears of no order.
        'POST /api/demo/orders/:id/payment': route(async ({ params, body, cookies, record }) => {
            const member = await signedIn(cookies);
            const order = orders.get(params.id);
            if (!order || order.memberId !== (member?.member_id ?? null)) {
                return [404, { message: 'No such order waiting for its payment.' }];
            }

            if (body.outcome === 'failed') {
                if (order.reservation) {
                    await cdp.call('DELETE', `/points/reservations/${order.reservation.reservation_id}`, { record });
                }
                orders.delete(order.id);

                return [200, { outcome: 'failed', order: orderView(order) }];
            }

            const { results } = await cdp.call('POST', '/events', { body: { events: [orderCompleted(order, { tenantId: cdp.tenantId })] }, record });
            orders.delete(order.id);

            return [results[0].status === 'rejected' ? 422 : 200, { outcome: 'paid', order: orderView(order), result: results[0] }];
        }),
    };
}

function orderView(order) {
    const bill = billOf(order.lines);
    const discount = order.reservation?.discount ?? 0;

    return { id: order.id, lines: order.lines, bill, points: order.reservation?.points ?? 0, discount, toPay: bill - discount };
}

function cookie(name, value, maxAge) {
    return `${name}=${encodeURIComponent(value)}; Max-Age=${maxAge}; Path=/; HttpOnly; SameSite=Lax`;
}
