const $ = (id) => document.getElementById(id);

async function api(method, path, body) {
    const response = await fetch(path, {
        method,
        headers: body ? { 'Content-Type': 'application/json' } : {},
        body: body ? JSON.stringify(body) : undefined,
    });
    const payload = await response.json();
    if (!response.ok) {
        throw new Error(payload.message);
    }

    return payload;
}

function cell(text) {
    const td = document.createElement('td');
    td.textContent = text;
    return td;
}

function orderForm(member) {
    const form = document.createElement('form');
    form.className = 'order';
    const amount = Object.assign(document.createElement('input'), {
        type: 'number', min: '0.01', step: '0.01', required: true, placeholder: '45.00', ariaLabel: `Order amount for ${member.number}`,
    });
    const button = Object.assign(document.createElement('button'), { type: 'submit', textContent: 'Record', className: 'primary' });
    form.append(amount, button);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        button.disabled = true;
        $('error').textContent = '';
        try {
            const result = await api('POST', `/api/staff/members/${encodeURIComponent(member.number)}/orders`, { amount: Number(amount.value) });
            log(result);
            await load();
        } catch (error) {
            $('error').textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });

    const td = document.createElement('td');
    td.append(form);
    return td;
}

function log({ member, earned, push }) {
    const pushed = push.pushed
        ? `pushed to the wallets (${push.notifiedDevices} Apple device${push.notifiedDevices === 1 ? '' : 's'} registered)`
        : `not pushed: ${push.reason ?? 'no change'}`;
    const item = document.createElement('li');
    item.textContent = `${new Date().toLocaleTimeString()} · ${member.number} earned ${earned} points, now ${member.points} (${member.tier}), ${pushed}`;
    $('log').prepend(item);
}

async function load() {
    const members = await api('GET', '/api/staff/members');
    $('empty').hidden = members.length > 0;
    $('members').replaceChildren(...members.map((member) => {
        const row = document.createElement('tr');
        row.append(
            cell(member.number),
            cell(member.phone),
            cell(member.points.toLocaleString('en-MY')),
            cell(member.tier),
            cell(member.hasPass ? 'Issued' : '—'),
            orderForm(member),
        );
        return row;
    }));
}

load().catch((error) => { $('error').textContent = error.message; });
