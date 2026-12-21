const MEMBER_KEY = 'hh.member';
const money = new Intl.NumberFormat('en-MY', { style: 'currency', currency: 'MYR' });
const $ = (id) => document.getElementById(id);

async function api(method, path, body) {
    const response = await fetch(path, {
        method,
        headers: body ? { 'Content-Type': 'application/json' } : {},
        body: body ? JSON.stringify(body) : undefined,
    });
    const payload = await response.json();
    if (!response.ok) {
        throw Object.assign(new Error(payload.message), { status: response.status });
    }

    return payload;
}

function storedMember() {
    try {
        return localStorage.getItem(MEMBER_KEY);
    } catch {
        return null;
    }
}

function rememberMember(number) {
    try {
        number ? localStorage.setItem(MEMBER_KEY, number) : localStorage.removeItem(MEMBER_KEY);
    } catch {
        // Private browsing: the Member joins again with the same phone next time.
    }
}

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

// Menu

async function showMenu() {
    const menu = await api('GET', '/api/menu');
    $('outlet').textContent = menu.outlet;

    for (const category of menu.categories) {
        const chip = el('a', 'chip', category.name);
        chip.href = `#${category.id}`;
        $('categories').append(chip);

        const section = el('section', 'category');
        section.id = category.id;
        section.append(el('h2', null, category.name));
        for (const item of category.items) {
            const row = el('div', 'item');
            row.append(el('span', null, item.name), el('span', 'price', money.format(item.price)));
            section.append(row);
        }
        $('menu').append(section);
    }
}

// Rewards

function walletButton(href, label, className) {
    const link = el('a', `wallet-button ${className}`, label);
    link.href = href;
    link.rel = 'noopener';
    return link;
}

function showCard(member) {
    $('join').hidden = true;
    $('card-view').hidden = false;
    $('points').textContent = member.points.toLocaleString('en-MY');
    $('tier').textContent = member.tier;
    $('number').textContent = member.number;
    $('next').textContent = member.nextTier
        ? `${member.nextTier.pointsToGo.toLocaleString('en-MY')} pts to ${member.nextTier.name}`
        : 'Top tier';

    const wallet = $('wallet');
    wallet.replaceChildren();
    $('wallet-error').textContent = member.walletError ?? '';

    if (member.wallet) {
        const apple = walletButton(member.wallet.appleUrl, 'Add to Apple Wallet', 'apple');
        const google = walletButton(member.wallet.googleUrl, 'Save to Google Wallet', 'google');
        // The phone's own wallet first; desktops and other phones see both.
        const ua = navigator.userAgent;
        if (/iPhone|iPad|iPod/.test(ua)) wallet.append(apple);
        else if (/Android/.test(ua)) wallet.append(google);
        else wallet.append(apple, google);
    } else if (!member.walletConfigured) {
        wallet.append(el('p', 'fine', 'Wallet cards are switched off on this server (no WalletWallet API key).'));
    } else {
        const retry = el('button', 'primary', 'Create my wallet card');
        retry.type = 'button';
        retry.addEventListener('click', () => $('join').requestSubmit());
        wallet.append(retry);
    }
}

function showJoin() {
    $('card-view').hidden = true;
    $('join').hidden = false;
}

async function showRewards() {
    const number = storedMember();
    if (!number) {
        showJoin();
        return;
    }

    try {
        showCard(await api('GET', `/api/members/${encodeURIComponent(number)}`));
    } catch (error) {
        if (error.status === 404) rememberMember(null);
        showJoin();
    }
}

$('join').addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = $('join').querySelector('button[type=submit]');
    button.disabled = true;
    $('join-error').textContent = '';

    try {
        const member = await api('POST', '/api/members', { phone: $('phone').value });
        rememberMember(member.number);
        showCard(member);
    } catch (error) {
        $('join-error').textContent = error.message;
    } finally {
        button.disabled = false;
    }
});

$('sign-out').addEventListener('click', () => {
    rememberMember(null);
    $('phone').value = '';
    showJoin();
});

// Tabs

function showView(id) {
    for (const tab of document.querySelectorAll('.tabs button')) {
        const active = tab.dataset.view === id;
        if (active) tab.setAttribute('aria-current', 'page');
        else tab.removeAttribute('aria-current');
        $(tab.dataset.view).hidden = !active;
    }
    if (id === 'rewards-view') showRewards();
    history.replaceState(null, '', id === 'rewards-view' ? '#rewards' : location.pathname);
}

for (const tab of document.querySelectorAll('.tabs button')) {
    tab.addEventListener('click', () => showView(tab.dataset.view));
}

// Back from Wallet, the points may have moved.
document.addEventListener('visibilitychange', () => {
    if (!document.hidden && !$('rewards-view').hidden) showRewards();
});

showMenu();
if (location.hash === '#rewards') showView('rewards-view');
