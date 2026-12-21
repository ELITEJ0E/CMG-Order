const money = new Intl.NumberFormat('en-MY', { style: 'currency', currency: 'MYR' });
const sen = (amount) => money.format(amount / 100);
const $ = (id) => document.getElementById(id);

// `checkingOut`: the phone was asked for at checkout, so a Sign-in goes on to the order, and a guest may skip it.
const state = { config: null, menu: null, prices: new Map(), cart: new Map(), challenge: null, member: null, guest: false, checkingOut: false };

/** What each CDP call saves, in the words of the consumer contract. */
const CAPTIONS = [
    [/^POST \/members\/otp$/, () => 'The CDP sends the phone a code. It saves nothing about the customer yet.'],
    [/^POST \/members\/verify$/, (status) => status === 201
        ? 'A new Member: the CDP saves the phone (verified), the name, the email, consent per channel, and that they joined through the mini program at this outlet.'
        : status === 200
            ? 'A returning Member: the CDP records the phone as verified again. Their profile and consent stay as they were.'
            : 'The code was not accepted: nothing is saved.'],
    [/^POST \/points\/reservations$/, () => 'The CDP holds the points on this order: off the bill, but not spent until the order is completed.'],
    [/^DELETE \/points\/reservations\//, () => 'The payment failed: the CDP gives the held points back. It never hears of the order.'],
    [/^POST \/events$/, (status, body) => body?.events?.[0]?.data?.member
        ? 'The paid order: the CDP saves it as a POS Order on the mini_program channel, for this Member. It spends the points held on it, and the Member earns on what they paid. It is processed in the background.'
        : 'The paid order, from a guest: the CDP saves it as a Walk-in\'s POS Order on the mini_program channel. Nobody earns points.'],
];

async function api(method, path, body) {
    const response = await fetch(path, {
        method,
        headers: body ? { 'Content-Type': 'application/json' } : {},
        body: body ? JSON.stringify(body) : undefined,
    });
    const payload = await response.json();
    for (const exchange of payload.cdp ?? []) showExchange(exchange);
    if (!response.ok) {
        throw Object.assign(new Error(payload.code ? `${payload.message} (${payload.code})` : payload.message), { status: response.status });
    }

    return payload;
}

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function show(screen) {
    for (const id of ['shop', 'identify', 'code-form', 'review', 'done']) $(id).hidden = id !== screen;
    $('account').textContent = state.member ? 'Sign out' : 'Sign in';
    $('account').hidden = screen !== 'shop';
    document.querySelector('.phone').scrollTop = 0;
}

async function busy(button, errorId, work) {
    button.disabled = true;
    $(errorId).textContent = '';
    try {
        await work();
    } catch (error) {
        $(errorId).textContent = error.message;
    } finally {
        button.disabled = false;
    }
}

// The log of CDP calls

function showExchange({ method, path, headers, body, status, response }) {
    $('no-exchanges').hidden = true;
    const call = `${method} ${path}`;
    const caption = CAPTIONS.find(([pattern]) => pattern.test(call))?.[1](status, body) ?? '';

    const entry = el('li', status < 300 ? 'exchange' : 'exchange refused');
    const details = el('details');
    details.open = true;
    const summary = el('summary');
    summary.append(el('code', null, call), el('span', 'status', String(status)));
    details.append(summary, el('p', 'caption', caption));

    const sent = [`${method} /api/v1/consumer${path}`, 'Authorization: Bearer (the service token)', ...Object.entries(headers).map(([name, value]) => `${name}: ${value}`)];
    details.append(el('h3', null, 'Sent'), el('pre', null, body ? `${sent.join('\n')}\n\n${JSON.stringify(body, null, 2)}` : sent.join('\n')));
    details.append(el('h3', null, 'Answered'), el('pre', null, response ? JSON.stringify(response, null, 2) : '(no body)'));
    entry.append(details);

    // The newest first; older ones fold away.
    for (const older of $('exchanges').querySelectorAll('details')) older.open = false;
    $('exchanges').prepend(entry);
}

// The menu and the cart

function renderMenu() {
    for (const category of state.menu.categories) {
        const section = el('section', 'category');
        section.append(el('h2', null, category.name));
        for (const item of category.items) {
            state.prices.set(item.code, Math.round(item.price * 100));
            const row = el('div', 'item');
            const name = el('span', null, item.name);
            name.dataset.code = item.code;
            name.dataset.name = item.name;
            const add = el('button', 'add', '+');
            add.type = 'button';
            add.setAttribute('aria-label', `Add ${item.name}`);
            add.addEventListener('click', () => {
                state.cart.set(item.code, (state.cart.get(item.code) ?? 0) + 1);
                renderCart();
            });
            row.append(name, el('span', 'price', money.format(item.price)), add);
            section.append(row);
        }
        $('menu').append(section);
    }
}

function cartTotal() {
    return [...state.cart].reduce((sum, [code, qty]) => sum + state.prices.get(code) * qty, 0);
}

function renderCart() {
    const count = [...state.cart.values()].reduce((sum, qty) => sum + qty, 0);
    for (const name of $('menu').querySelectorAll('[data-code]')) {
        const qty = state.cart.get(name.dataset.code);
        name.textContent = qty ? `${qty} × ${name.dataset.name}` : name.dataset.name;
    }
    $('cart').hidden = count === 0;
    $('cart-count').textContent = `${count} item${count === 1 ? '' : 's'}`;
    $('cart-total').textContent = sen(cartTotal());
}

function showShop() {
    state.cart.clear();
    state.guest = false;
    state.checkingOut = false;
    renderCart();
    show('shop');
}

$('checkout').addEventListener('click', () => {
    state.checkingOut = true;
    if (state.member) showReview();
    else showIdentify();
});

for (const back of document.querySelectorAll('[data-back]')) {
    back.addEventListener('click', () => {
        state.checkingOut = false;
        show('shop');
    });
}

// Sign-in: at checkout, or from the top bar

function showIdentify() {
    $('identify-title').textContent = state.checkingOut ? 'Earn points on this order' : 'Sign in to Hungry House Rewards';
    $('guest').hidden = !state.checkingOut;
    $('identify-error').textContent = '';
    show('identify');
    $('phone').focus();
}

$('account').addEventListener('click', async () => {
    if (!state.member) {
        state.checkingOut = false;
        showIdentify();
        return;
    }
    await api('POST', '/api/demo/sign-out');
    signedOut();
});

$('identify').addEventListener('submit', (event) => {
    event.preventDefault();
    busy(event.submitter, 'identify-error', async () => {
        const { challenge } = await api('POST', '/api/demo/code', { phone: $('phone').value });
        state.challenge = challenge;
        $('sent-to').textContent = challenge.sent_to;
        $('code').value = '';
        $('code-error').textContent = '';
        show('code-form');
        $('code').focus();
    });
});

$('guest').addEventListener('click', () => {
    state.guest = true;
    showReview();
});

$('code-form').addEventListener('submit', (event) => {
    event.preventDefault();
    busy(event.submitter, 'code-error', async () => {
        const { member } = await api('POST', '/api/demo/sign-in', {
            challenge_id: state.challenge.challenge_id,
            code: $('code').value.trim(),
            first_name: $('first-name').value.trim() || null,
            email: $('email').value.trim() || null,
            consent: { sms: $('consent-sms').checked, whatsapp: $('consent-whatsapp').checked, email: $('consent-email').checked },
        });
        signedIn(member);
        if (state.checkingOut) showReview();
        else show('shop');
    });
});

$('other-number').addEventListener('click', showIdentify);

function signedIn(member) {
    state.member = member;
    state.guest = false;
    $('card').hidden = false;
    $('greeting').textContent = member.first_name ? `Hi, ${member.first_name}` : 'Hungry House';
    $('points').textContent = member.points_available.toLocaleString('en-MY');
    $('tier').textContent = member.tier?.name ?? member.tier ?? '—';
    $('as-of').textContent = `${member.joined ? 'Joined' : 'Signed in'} ${new Date(member.signed_in_at).toLocaleTimeString('en-MY')}. Points as of then: sign in again to see what an order earned.`;
    $('cdp-member').href = `${state.config.cdpUrl}/members/${member.member_id}`;
    $('cdp-member').hidden = false;
}

function signedOut() {
    state.member = null;
    state.challenge = null;
    $('card').hidden = true;
    $('cdp-member').hidden = true;
    show('shop');
}

// Review and pay

function showReview() {
    const total = cartTotal();
    $('who').textContent = state.member
        ? `Earning points as ${state.member.first_name ?? 'a Member'} (${state.member.points_available.toLocaleString('en-MY')} points to spend).`
        : 'Ordering as a guest: this order earns no points.';

    // Whole hundreds of points, no more than the Member has or the bill is worth.
    const most = state.member ? Math.floor(Math.min(state.member.points_available, total) / 100) * 100 : 0;
    const step = Math.max(100, Math.ceil(most / 100 / 10) * 100);
    const choices = [0];
    for (let points = step; points < most; points += step) choices.push(points);
    if (most > 0) choices.push(most);
    $('spend').replaceChildren(...choices.map((points) => {
        const option = el('option', null, points ? `${points.toLocaleString('en-MY')} points: −${sen(points)}` : 'None');
        option.value = points;
        return option;
    }));
    $('spend-field').hidden = most === 0;
    $('review-error').textContent = '';
    renderBill();
    show('review');
}

function renderBill() {
    const points = Number($('spend').value) || 0;
    const rows = [...state.cart].map(([code, qty]) => [`${qty} × ${state.menu.categories.flatMap((category) => category.items).find((item) => item.code === code).name}`, sen(state.prices.get(code) * qty)]);
    if (points) rows.push([`${points.toLocaleString('en-MY')} points`, `−${sen(points)}`]);
    rows.push(['To pay', sen(cartTotal() - points)]);
    $('bill').replaceChildren(...rows.map(([label, amount], index) => {
        const row = el('div', index === rows.length - 1 ? 'bill-row total' : 'bill-row');
        row.append(el('span', null, label), el('span', 'price', amount));
        return row;
    }));
}

$('spend').addEventListener('change', renderBill);

// Placing the order holds the points; the gateway's answer then completes it, or releases them.
for (const outcome of ['paid', 'failed']) {
    $(outcome).addEventListener('click', (event) => {
        busy(event.currentTarget, 'review-error', async () => {
            const { order } = await api('POST', '/api/demo/orders', {
                lines: [...state.cart].map(([code, qty]) => ({ code, qty })),
                points: Number($('spend').value) || 0,
            });
            const result = await api('POST', `/api/demo/orders/${order.id}/payment`, { outcome });
            $('done-title').textContent = outcome === 'paid' ? 'Thank you!' : 'Payment failed';
            $('done-text').textContent = outcome === 'failed'
                ? `${order.points ? `Your ${order.points.toLocaleString('en-MY')} points are back. ` : ''}Nothing was charged.`
                : state.member
                    ? `You paid ${sen(order.toPay)}. The CDP ${result.result.status} the order: your points update once it is processed.`
                    : `You paid ${sen(order.toPay)}. The CDP ${result.result.status} the order as a Walk-in's.`;
            show('done');
        });
    });
}

$('again').addEventListener('click', showShop);

// Start

async function start() {
    const [config, menu] = await Promise.all([api('GET', '/api/demo'), api('GET', '/api/menu')]);
    state.config = config;
    state.menu = menu;
    $('context').textContent = `Tenant ${config.tenantId} · outlet ${config.outletId} · calling ${config.cdpUrl} as ${config.clientId}`;
    $('fake-phone').href = `${config.cdpUrl}/dev/fake-phone`;
    renderMenu();
    if (config.member) signedIn(config.member);
    showShop();
}

start().catch((error) => {
    $('context').textContent = `The demo could not start: ${error.message}`;
});
