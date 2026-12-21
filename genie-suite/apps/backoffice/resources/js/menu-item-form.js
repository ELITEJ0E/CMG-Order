// Menu item editor: dynamic modifier groups + modifiers (options). Each option
// carries an additional charge. "Size" is just a group named Size, with options
// Regular/Large that may add a charge. (Pricing base is per-tier, handled in a
// separate server-rendered section.)

const data = window.ITEM_DATA || { currency: 'MYR', groups: [] };

let groupSeq = 0;
const groupsEl = document.getElementById('groups');

function groupRow({ key, name = '', required = false, min = 0, max = '', modifiers = [] }) {
    const el = document.createElement('div');
    el.className = 'rounded-xl border border-slate-200 p-4';
    el.dataset.groupKey = key;
    el.innerHTML = `
        <div class="flex items-center gap-2">
            <input name="groups[${key}][name]" value="${escapeHtml(name)}" placeholder="Group name (e.g. Size, Toppings)"
                   class="flex-1 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium shadow-sm focus:border-genie-500 focus:outline-none">
            <label class="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" name="groups[${key}][required]" value="1" ${required ? 'checked' : ''} class="text-genie-600"> Required</label>
            <button type="button" class="remove-group rounded-lg px-2 py-1 text-xs font-medium text-red-500 hover:bg-red-50">Remove</button>
        </div>
        <div class="mt-2 flex items-center gap-3 text-xs text-slate-500">
            <label class="flex items-center gap-1">Min <input name="groups[${key}][min_select]" type="number" min="0" value="${min}" class="w-16 rounded border border-slate-200 px-2 py-1"></label>
            <label class="flex items-center gap-1">Max <input name="groups[${key}][max_select]" type="number" min="0" value="${max}" placeholder="∞" class="w-16 rounded border border-slate-200 px-2 py-1"></label>
            <span class="text-slate-400">(e.g. Size = required, min 1, max 1)</span>
        </div>
        <div class="mt-3">
            <p class="text-xs font-medium text-slate-500">Options</p>
            <div class="modifiers mt-1 space-y-2"></div>
            <button type="button" class="add-modifier mt-2 rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">+ Option</button>
        </div>
    `;
    el.querySelector('.remove-group').addEventListener('click', () => el.remove());
    const modsEl = el.querySelector('.modifiers');
    el.querySelector('.add-modifier').addEventListener('click', () => modsEl.appendChild(modifierRow(key)));
    modifiers.forEach((m) => modsEl.appendChild(modifierRow(key, m)));
    return el;
}

function modifierRow(groupKey, { name = '', price = '', image = null } = {}) {
    const mKey = `m${Math.random().toString(36).slice(2, 8)}`;
    const row = document.createElement('div');
    row.className = 'flex items-center gap-2';
    row.innerHTML = `
        <input name="groups[${groupKey}][modifiers][${mKey}][name]" value="${escapeHtml(name)}" placeholder="Option (e.g. Large)"
               class="flex-1 rounded-lg border border-slate-200 px-3 py-1.5 text-sm shadow-sm focus:border-genie-500 focus:outline-none">
        <div class="flex items-center gap-1" title="Additional charge"><span class="text-xs text-slate-400">+${data.currency}</span>
            <input name="groups[${groupKey}][modifiers][${mKey}][price]" type="number" step="0.01" min="0" value="${price}" placeholder="0.00"
                   class="w-24 rounded-lg border border-slate-200 px-3 py-1.5 text-sm shadow-sm focus:border-genie-500 focus:outline-none"></div>
        <input name="groups[${groupKey}][modifiers][${mKey}][image]" type="file" accept="image/*" class="w-32 text-xs text-slate-500">
        <button type="button" class="remove-modifier rounded-lg px-2 py-1 text-xs font-medium text-red-500 hover:bg-red-50">×</button>
    `;
    if (image) {
        const note = document.createElement('span');
        note.className = 'text-xs text-slate-400';
        note.textContent = '(has image)';
        row.insertBefore(note, row.querySelector('.remove-modifier'));
    }
    row.querySelector('.remove-modifier').addEventListener('click', () => row.remove());
    return row;
}

function addGroup(group = {}) {
    const key = `g${groupSeq++}`;
    groupsEl.appendChild(groupRow({ key, ...group }));
}

function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

document.getElementById('add-group')?.addEventListener('click', () => addGroup());

// Seed existing groups (edit mode).
(data.groups || []).forEach((g) => {
    addGroup({ name: g.name, required: g.required, min: g.min_select ?? 0, max: g.max_select ?? '', modifiers: g.modifiers || [] });
});
