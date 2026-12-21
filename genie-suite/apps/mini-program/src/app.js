import { readFileSync } from 'node:fs';
import { maskedPhone, malaysianMobile } from './phone.js';
import { demoRoutes } from './demo.js';
import { nextTier, passBody, pointsEarned, tierFor } from './loyalty.js';

const PUBLIC = new URL('../public/', import.meta.url);

const STATIC = {
    '/': ['index.html', 'text/html; charset=utf-8'],
    '/staff': ['staff.html', 'text/html; charset=utf-8'],
    '/demo': ['demo.html', 'text/html; charset=utf-8'],
    '/app.css': ['app.css', 'text/css; charset=utf-8'],
    '/menu.js': ['menu.js', 'text/javascript; charset=utf-8'],
    '/staff.js': ['staff.js', 'text/javascript; charset=utf-8'],
    '/demo.js': ['demo.js', 'text/javascript; charset=utf-8'],
};

class HttpError extends Error {
    constructor(status, message) {
        super(message);
        this.status = status;
    }
}

/**
 * The mini program's HTTP handler. `wallet` is a WalletWallet client, or null when no API key is set: the menu and
 * rewards still work, but no wallet card is issued.
 *
 * Staff routes have no sign-in, and a phone number alone opens a Member's card: fine for a POC on a private network,
 * not for production (the CDP's consumer API signs Members in with phone + OTP).
 *
 * `cdp`, a client of the CDP's consumer API (src/cdp.js), adds the routes of /demo, which signs Members in and sends
 * their orders through the CDP as the Mini Program Backend, at the CDP's `outletId`.
 */
export function createApp({ menu, store, wallet, publicUrl = null, cdp = null, outletId = 'HH-BANGSAR', log = console }) {
    const routes = {
        ...(cdp && demoRoutes({ cdp, menu, outletId, log })),

        'GET /api/menu': () => [200, menu],

        // Join, or come back with the same phone. Issues the wallet card if the Member has none yet.
        'POST /api/members': async ({ body }) => {
            const phone = malaysianMobile(body.phone);
            if (!phone) {
                throw new HttpError(422, 'Enter a Malaysian mobile number, like 012-345 6789.');
            }

            const existing = store.findByPhone(phone);
            const member = existing ?? store.create(phone);
            const walletError = await issuePass(member);

            return [existing ? 200 : 201, memberView(member, walletError)];
        },

        'GET /api/members/:number': ({ params }) => [200, memberView(findMember(params.number))],

        'GET /api/staff/members': () => [200, store.all().map((member) => staffView(member))],

        // Stands in for a Genie POS OrderCompleted event: earns points, then pushes the new balance to the wallets.
        'POST /api/staff/members/:number/orders': async ({ params, body }) => {
            const member = findMember(params.number);
            const amount = Number(body.amount);
            if (!(amount > 0 && amount <= 10_000)) {
                throw new HttpError(422, 'Enter an order amount in RM.');
            }

            const earned = pointsEarned(member.points, amount);
            member.points += earned;
            store.save(member);

            return [200, { member: staffView(member), earned, push: await pushPass(member) }];
        },
    };

    function findMember(number) {
        const member = store.get(number);
        if (!member) {
            throw new HttpError(404, 'No such Member.');
        }

        return member;
    }

    function body(member) {
        return passBody(member, { menuUrl: publicUrl });
    }

    /** Returns an error message for the Member to see, or null. */
    async function issuePass(member) {
        if (member.pass || !wallet) {
            return null;
        }

        try {
            const created = await wallet.createPass(body(member));
            member.pass = {
                serial: created.serialNumber,
                shareUrl: created.shareUrl,
                googleSaveUrl: created.googleSaveUrl,
                issuedAt: new Date().toISOString(),
            };
            store.save(member);

            return null;
        } catch (error) {
            log.error(`Issuing a pass for ${member.number} failed: ${error.message}`);

            return 'Your wallet card could not be created. Try again in a moment.';
        }
    }

    /** A PUT replaces the whole pass, so a push that fails is made good by the next one. */
    async function pushPass(member) {
        if (!member.pass || !wallet) {
            return { pushed: false, reason: wallet ? 'No wallet card yet' : 'Wallet not configured' };
        }

        try {
            const result = await wallet.updatePass(member.pass.serial, body(member));

            return { pushed: !result.unchanged, notifiedDevices: result.notifiedDevices };
        } catch (error) {
            log.error(`Updating the pass for ${member.number} failed: ${error.message}`);

            return { pushed: false, reason: error.message };
        }
    }

    function memberView(member, walletError = null) {
        return {
            number: member.number,
            points: member.points,
            tier: tierFor(member.points).name,
            nextTier: nextTier(member.points),
            wallet: member.pass
                ? { appleUrl: member.pass.shareUrl, googleUrl: member.pass.googleSaveUrl }
                : null,
            walletConfigured: Boolean(wallet),
            walletError,
        };
    }

    function staffView(member) {
        return {
            number: member.number,
            phone: maskedPhone(member.phone),
            points: member.points,
            tier: tierFor(member.points).name,
            joinedAt: member.joinedAt,
            hasPass: Boolean(member.pass),
        };
    }

    function match(method, pathname) {
        for (const [route, handler] of Object.entries(routes)) {
            const [routeMethod, routePath] = route.split(' ');
            const names = [];
            const pattern = routePath.replace(/:(\w+)/g, (_, name) => {
                names.push(name);
                return '([^/]+)';
            });
            const found = method === routeMethod && pathname.match(new RegExp(`^${pattern}$`));
            if (found) {
                return { handler, params: Object.fromEntries(names.map((name, i) => [name, decodeURIComponent(found[i + 1])])) };
            }
        }

        return null;
    }

    return async function handle(request, response) {
        const { pathname } = new URL(request.url, 'http://localhost');

        try {
            if (request.method === 'GET' && STATIC[pathname]) {
                const [file, type] = STATIC[pathname];
                response.writeHead(200, { 'Content-Type': type, 'Cache-Control': 'no-cache' });
                response.end(readFileSync(new URL(file, PUBLIC)));
                return;
            }

            const route = match(request.method, pathname);
            if (!route) {
                throw new HttpError(404, 'Not found.');
            }

            const [status, payload, headers] = await route.handler({ params: route.params, body: await readJson(request), cookies: readCookies(request) });
            sendJson(response, status, payload, headers);
        } catch (error) {
            if (!(error instanceof HttpError)) {
                log.error(error);
            }
            sendJson(response, error.status ?? 500, { message: error instanceof HttpError ? error.message : 'Something went wrong.' });
        }
    };
}

async function readJson(request) {
    if (request.method === 'GET') {
        return {};
    }

    let raw = '';
    for await (const chunk of request) {
        raw += chunk;
        if (raw.length > 10_000) {
            throw new HttpError(413, 'Request too large.');
        }
    }

    try {
        return raw ? JSON.parse(raw) : {};
    } catch {
        throw new HttpError(400, 'Request body is not JSON.');
    }
}

function readCookies(request) {
    return Object.fromEntries((request.headers.cookie ?? '').split(';').flatMap((pair) => {
        const at = pair.indexOf('=');
        return at > 0 ? [[pair.slice(0, at).trim(), decodeURIComponent(pair.slice(at + 1).trim())]] : [];
    }));
}

function sendJson(response, status, payload, headers = {}) {
    response.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', ...headers });
    response.end(JSON.stringify(payload));
}
