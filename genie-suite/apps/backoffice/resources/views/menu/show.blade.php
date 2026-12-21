@extends('layouts.app')

@section('title', $menu->name.' — Genie Portal')
@section('heading', 'Menu')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <a href="{{ route('portal.menus.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-slate-500 transition hover:text-slate-900">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02z" clip-rule="evenodd"/></svg>
            Back to menus
        </a>
        <div class="flex items-center gap-4">
            <span class="text-sm text-slate-500">Tiers: @forelse($menu->tiers as $t){{ $t->tier }}@if(!$loop->last), @endif @empty none @endforelse</span>
            <a href="{{ route('portal.menus.edit', $menu->id) }}" class="text-sm font-medium text-genie-600 hover:text-genie-700">Edit menu</a>
        </div>
    </div>

    @if (session('status'))
        <div role="status" class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">{{ session('status') }}</div>
    @endif

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="grid gap-0 lg:grid-cols-[22rem_1fr]"
             id="menu-board"
             data-category-reorder-url="{{ route('portal.menus.categories.reorder', $menu->id) }}"
             data-csrf="{{ csrf_token() }}">

            {{-- LEFT: categories --}}
            <div class="border-b border-slate-100 p-5 lg:border-b-0 lg:border-r">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900">Categories</h2>
                    <a href="{{ route('portal.menus.categories.create', $menu->id) }}"
                       class="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-50" title="Add category">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5"><path d="M10 5a.75.75 0 0 1 .75.75v3.5h3.5a.75.75 0 0 1 0 1.5h-3.5v3.5a.75.75 0 0 1-1.5 0v-3.5h-3.5a.75.75 0 0 1 0-1.5h3.5v-3.5A.75.75 0 0 1 10 5z"/></svg>
                    </a>
                </div>
                <p class="mt-1 text-xs text-slate-400">Drag to adjust categories sequence</p>

                {{-- Active / Inactive filter --}}
                <div class="mt-4 grid grid-cols-2 rounded-full bg-slate-100 p-1 text-sm font-medium">
                    <button type="button" data-filter="active" class="filter-tab rounded-full py-1.5 text-white" style="background: var(--genie-filter, #15803d)">Active</button>
                    <button type="button" data-filter="inactive" class="filter-tab rounded-full py-1.5 text-slate-500">Inactive</button>
                </div>

                <ul id="category-list" class="mt-4 space-y-2">
                    @forelse ($menu->categories as $category)
                        <li class="category-row flex items-center justify-between rounded-xl border border-slate-200 bg-white p-3 shadow-sm transition"
                            draggable="true"
                            data-id="{{ $category->id }}"
                            data-status="{{ $category->status ? 'active' : 'inactive' }}"
                            data-items-url="{{ route('portal.menus.categories.items.list', [$menu->id, $category->id]) }}"
                            data-name="{{ $category->name }}">
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="drag-handle cursor-grab text-slate-300">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5"><path d="M8 5a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM8 10a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM8 15a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM14 5a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM14 10a1 1 0 1 1-2 0 1 1 0 0 1 2 0zM14 15a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"/></svg>
                                </span>
                                <span class="truncate text-sm font-medium text-slate-800">{{ $category->name }}</span>
                            </div>
                            <a href="{{ route('portal.menus.categories.edit', [$menu->id, $category->id]) }}" class="text-slate-400 transition hover:text-slate-700" title="Edit category">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path d="M13.586 3.586a2 2 0 1 1 2.828 2.828l-8.5 8.5A2 2 0 0 1 6.5 15.5l-3 1 1-3a2 2 0 0 1 .414-.586z"/></svg>
                            </a>
                        </li>
                    @empty
                        <li class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500" data-empty>No categories yet. Use + to add one.</li>
                    @endforelse
                </ul>
            </div>

            {{-- RIGHT: items of the selected category --}}
            <div class="p-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900">Items</h2>
                    <a id="items-add" href="#" class="hidden grid h-8 w-8 place-items-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-50" title="Add item">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5"><path d="M10 5a.75.75 0 0 1 .75.75v3.5h3.5a.75.75 0 0 1 0 1.5h-3.5v3.5a.75.75 0 0 1-1.5 0v-3.5h-3.5a.75.75 0 0 1 0-1.5h3.5v-3.5A.75.75 0 0 1 10 5z"/></svg>
                    </a>
                </div>
                <p class="mt-1 text-xs text-slate-400">Drag to adjust items sequence</p>

                <ul id="item-list" class="mt-4 space-y-2" data-csrf="{{ csrf_token() }}">
                    <li class="rounded-xl border border-dashed border-slate-200 p-8 text-center text-sm text-slate-400" data-items-placeholder>
                        Select a category to see its items.
                    </li>
                </ul>
            </div>
        </div>
    </div>

    @vite(['resources/js/menu-board.js'])
@endsection
