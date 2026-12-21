// Two-pane menu board: categories (left) + items of the selected category (right).
// Both panes support drag-to-reorder; the Active/Inactive tabs filter categories.

const board = document.getElementById('menu-board');
if (board) {
    const csrf = board.dataset.csrf;
    const categoryReorderUrl = board.dataset.categoryReorderUrl;

    const categoryList = document.getElementById('category-list');
    const itemList = document.getElementById('item-list');
    const itemsAdd = document.getElementById('items-add');

    let currentFilter = 'active';
    let selectedCategory = null;

    // ---- Active / Inactive filter ----
    const tabs = board.querySelectorAll('.filter-tab');
    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            currentFilter = tab.dataset.filter;
            tabs.forEach((t) => {
                const on = t.dataset.filter === currentFilter;
                t.classList.toggle('text-white', on);
                t.classList.toggle('text-slate-500', !on);
                t.style.background = on ? '#15803d' : 'transparent';
            });
            applyFilter();
        });
    });

    function applyFilter() {
        let firstVisible = null;
        categoryList.querySelectorAll('.category-row').forEach((row) => {
            const show = row.dataset.status === currentFilter;
            row.classList.toggle('hidden', !show);
            if (show && !firstVisible) firstVisible = row;
        });
        // Auto-select the first visible category in this filter.
        if (firstVisible) selectCategory(firstVisible);
        else renderItemsPlaceholder('No categories in this view.');
    }

    // ---- Category selection ----
    function selectCategory(row) {
        selectedCategory = row;
        categoryList.querySelectorAll('.category-row').forEach((r) => {
            r.classList.remove('ring-2', 'ring-genie-400');
            r.style.background = '';
        });
        row.classList.add('ring-2', 'ring-genie-400');
        row.style.background = 'rgba(21,128,61,.06)';
        loadItems(row.dataset.itemsUrl);
    }

    categoryList.querySelectorAll('.category-row').forEach((row) => {
        row.addEventListener('click', (e) => {
            if (e.target.closest('a') || e.target.closest('.drag-handle')) return;
            selectCategory(row);
        });
    });

    // ---- Items pane ----
    function renderItemsPlaceholder(text) {
        itemList.innerHTML = `<li class="rounded-xl border border-dashed border-slate-200 p-8 text-center text-sm text-slate-400">${text}</li>`;
        itemsAdd.classList.add('hidden');
    }

    async function loadItems(url) {
        renderItemsPlaceholder('Loading…');
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            itemsAdd.href = data.create_url;
            itemsAdd.classList.remove('hidden');
            itemList.dataset.reorderUrl = data.reorder_url;

            if (!data.items.length) {
                renderItemsPlaceholder('No items in this category yet. Use + to add one.');
                itemsAdd.classList.remove('hidden');
                return;
            }

            itemList.innerHTML = '';
            data.items.forEach((item) => {
                const li = document.createElement('li');
                li.className = 'flex items-center justify-between rounded-xl border border-slate-200 bg-white p-3 shadow-sm';
                li.draggable = true;
                li.dataset.id = item.id;
                const price = item.price_from !== null
                    ? `<span class="ml-2 text-xs text-slate-400">${data.currency} ${item.price_from.toFixed(2)}</span>`
                    : `<span class="ml-2 text-xs text-amber-600">no price</span>`;
                const status = item.status ? '' : '<span class="ml-2 text-xs text-slate-400">(inactive)</span>';
                li.innerHTML = `
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="drag-handle cursor-grab text-slate-300"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5"><path d="M8 5a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM8 10a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM8 15a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM14 5a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM14 10a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM14 15a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"/></svg></span>
                        <span class="truncate text-sm font-medium text-slate-800">${escapeHtml(item.name)}</span>${price}${status}
                    </div>
                    <a href="${item.edit_url}" class="text-slate-400 transition hover:text-slate-700" title="Edit item"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path d="M13.586 3.586a2 2 0 1 1 2.828 2.828l-8.5 8.5A2 2 0 0 1 6.5 15.5l-3 1 1-3a2 2 0 0 1 .414-.586z"/></svg></a>`;
                itemList.appendChild(li);
            });
            enableDragReorder(itemList, () => persist(itemList.dataset.reorderUrl, itemList));
        } catch (e) {
            renderItemsPlaceholder('Could not load items.');
        }
    }

    // ---- Drag reorder (shared) ----
    function enableDragReorder(list, onDrop) {
        let dragging = null;
        list.querySelectorAll('li[draggable]').forEach((li) => {
            li.addEventListener('dragstart', () => { dragging = li; li.classList.add('opacity-50'); });
            li.addEventListener('dragend', () => { dragging = null; li.classList.remove('opacity-50'); onDrop(); });
            li.addEventListener('dragover', (e) => {
                e.preventDefault();
                const after = [...list.querySelectorAll('li[draggable]:not(.opacity-50)')]
                    .find((el) => e.clientY < el.getBoundingClientRect().top + el.offsetHeight / 2);
                if (after) list.insertBefore(dragging, after); else list.appendChild(dragging);
            });
        });
    }

    function persist(url, list) {
        if (!url) return;
        const order = [...list.querySelectorAll('li[draggable]')].map((li) => li.dataset.id);
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
            body: JSON.stringify({ order }),
        });
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    // Category drag-reorder persists to the category reorder endpoint.
    enableDragReorder(categoryList, () => persist(categoryReorderUrl, categoryList));

    // Initial state.
    applyFilter();
}
