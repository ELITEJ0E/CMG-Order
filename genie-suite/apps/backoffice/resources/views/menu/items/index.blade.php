@extends('layouts.app')

@section('title', $category->name.' items — Genie Portal')
@section('heading', $category->name.' items')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <a href="{{ route('portal.menus.show', $menu->id) }}" class="inline-flex items-center gap-1 text-sm font-medium text-slate-500 transition hover:text-slate-900">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02z" clip-rule="evenodd"/></svg>
            Back to {{ $menu->name }}
        </a>
        <a href="{{ route('portal.menus.categories.items.create', [$menu->id, $category->id]) }}"
           class="inline-flex items-center gap-1.5 rounded-full bg-genie-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path d="M10 5a.75.75 0 0 1 .75.75v3.5h3.5a.75.75 0 0 1 0 1.5h-3.5v3.5a.75.75 0 0 1-1.5 0v-3.5h-3.5a.75.75 0 0 1 0-1.5h3.5v-3.5A.75.75 0 0 1 10 5z"/></svg>
            Add item
        </a>
    </div>

    @if (session('status'))
        <div role="status" class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">{{ session('status') }}</div>
    @endif

    <p class="mb-3 text-sm font-semibold text-slate-900">Items <span class="text-slate-400">(drag to reorder)</span></p>

    <ul id="item-list" class="space-y-2" data-reorder-url="{{ route('portal.menus.categories.items.reorder', [$menu->id, $category->id]) }}" data-csrf="{{ csrf_token() }}">
        @forelse ($items as $item)
            <li class="flex items-center justify-between rounded-xl border border-slate-200 bg-white p-3 shadow-sm" draggable="true" data-id="{{ $item->id }}">
                <div class="flex items-center gap-3">
                    <span class="cursor-grab text-slate-300"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5"><path d="M7 4a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM7 10a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM7 16a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM13 4a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM13 10a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM13 16a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"/></svg></span>
                    <span class="grid h-11 w-11 place-items-center overflow-hidden rounded-lg bg-slate-100">
                        @if ($item->image)<img src="{{ \Illuminate\Support\Facades\Storage::url($item->image) }}" class="h-full w-full object-cover">@else<span class="text-sm font-semibold text-slate-400">{{ strtoupper(substr($item->name,0,1)) }}</span>@endif
                    </span>
                    <div>
                        <p class="font-medium text-slate-900">{{ $item->name }}</p>
                        <p class="text-xs text-slate-500">
                            @if ($item->tierPrices->isNotEmpty())
                                {{ $currentBusiness->currency ?? 'MYR' }} {{ number_format((float) $item->tierPrices->min('price'), 2) }}@if($item->tierPrices->count() > 1)+@endif
                                · {{ $item->tierPrices->count() }} tier{{ $item->tierPrices->count() > 1 ? 's' : '' }} priced
                            @else
                                <span class="text-amber-600">No pricing set</span>
                            @endif
                            · {{ $item->status ? 'Active' : 'Inactive' }}
                        </p>
                    </div>
                </div>
                <a href="{{ route('portal.menus.categories.items.edit', [$menu->id, $category->id, $item->id]) }}" class="text-sm font-medium text-genie-600 hover:text-genie-700">Edit</a>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">No items yet. Add your first item.</li>
        @endforelse
    </ul>

    <script>
        (function () {
            const list = document.getElementById('item-list');
            if (!list) return;
            let dragging = null;
            list.querySelectorAll('li[draggable]').forEach((li) => {
                li.addEventListener('dragstart', () => { dragging = li; li.classList.add('opacity-50'); });
                li.addEventListener('dragend', () => { dragging = null; li.classList.remove('opacity-50'); persist(); });
                li.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    const after = [...list.querySelectorAll('li[draggable]:not(.opacity-50)')]
                        .find(el => e.clientY < el.getBoundingClientRect().top + el.offsetHeight / 2);
                    if (after) list.insertBefore(dragging, after); else list.appendChild(dragging);
                });
            });
            function persist() {
                const order = [...list.querySelectorAll('li[draggable]')].map(li => li.dataset.id);
                fetch(list.dataset.reorderUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': list.dataset.csrf, 'Accept': 'application/json' }, body: JSON.stringify({ order }) });
            }
        })();
    </script>
@endsection
