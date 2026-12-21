@extends('layouts.app')

@php
    $isEdit = $item->exists;
    // Availability windows keyed by day (for the time-control section below).
    $avails = collect($itemData['availabilities'] ?? [])->keyBy('day');
@endphp

@section('title', ($isEdit ? 'Edit item' : 'New item').' — Genie Portal')
@section('heading', $isEdit ? 'Edit item' : 'New item')

@section('content')
    <div class="pw">
        <a href="{{ route('portal.menus.show', $menu->id) }}" class="mb-6 inline-flex items-center gap-1 text-sm font-medium text-slate-500 transition hover:text-slate-900">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02z" clip-rule="evenodd"/></svg>
            Back to {{ $menu->name }}
        </a>

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        @if (session('status'))
            <div role="status" class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ $isEdit ? route('portal.menus.categories.items.update', [$menu->id, $category->id, $item->id]) : route('portal.menus.categories.items.store', [$menu->id, $category->id]) }}"
              enctype="multipart/form-data" class="space-y-6" id="item-form">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            <div class="pw-cols">
            <div class="pw-col">
            {{-- Base --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Item details</h2>
                <div class="mt-5 space-y-5">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name</label>
                        <input id="name" name="name" value="{{ old('name', $item->name) }}" required
                               class="mt-2 block w-full rounded-xl border border-slate-200 px-4 py-2.5 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30">
                    </div>
                    <div>
                        <label for="description" class="block text-sm font-medium text-slate-700">Description</label>
                        <textarea id="description" name="description" rows="2"
                                  class="mt-2 block w-full rounded-xl border border-slate-200 px-4 py-2.5 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30">{{ old('description', $item->description) }}</textarea>
                    </div>
                    <div>
                        <label for="image" class="block text-sm font-medium text-slate-700">Image</label>
                        @if ($item->image)<img src="{{ \Illuminate\Support\Facades\Storage::url($item->image) }}" class="mt-1 h-12 w-12 rounded-lg object-cover">@endif
                        <input id="image" name="image" type="file" accept="image/*"
                               class="mt-2 block w-full text-sm text-slate-600 file:mr-3 file:rounded-full file:border-0 file:bg-genie-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-genie-700 hover:file:bg-genie-100">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="status" value="1" @checked(old('status', $item->status ?? true)) class="h-4 w-4 rounded border-slate-300 text-genie-600 focus:ring-genie-500">
                        Active
                    </label>
                </div>
            </section>

            {{-- Tier pricing: base price per tier the menu is assigned to --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Pricing by tier</h2>
                <p class="mt-1 text-xs text-slate-500">Base price for each tier this menu serves. The final price adds any modifier charges.</p>
                @php($tierPrices = $itemData['tierPrices'] ?? [])
                @if (empty($menuTiers))
                    <div class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center text-sm text-slate-500">
                        This menu has no tiers yet. <a href="{{ route('portal.menus.edit', $menu->id) }}" class="font-medium text-genie-600 hover:text-genie-700">Assign tiers to the menu</a> to set pricing.
                    </div>
                @else
                    <div class="mt-4 space-y-2">
                        @foreach ($menuTiers as $tier)
                            <div class="grid grid-cols-[8rem_auto] items-center gap-3 text-sm">
                                <span class="font-medium text-slate-700">Tier {{ $tier }}</span>
                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-slate-400">{{ $currency }}</span>
                                    <input name="tier_prices[{{ $tier }}]" type="number" step="0.01" min="0"
                                           value="{{ old('tier_prices.'.$tier, $tierPrices[$tier] ?? '') }}" placeholder="0.00"
                                           class="w-32 rounded-lg border border-slate-200 px-3 py-1.5 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30">
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            </div>
            <div class="pw-col">
            {{-- Modifier groups (Size, Toppings, ...). Each option carries an
                 additional charge. "Size" is just a group named Size. --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Modifier groups</h2>
                        <p class="mt-1 text-xs text-slate-500">Size, Toppings, etc. Each option can add a charge (e.g. Large +3.00).</p>
                    </div>
                    <button type="button" id="add-group" class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">+ Group</button>
                </div>
                <div id="groups" class="mt-4 space-y-4"></div>
            </section>

            {{-- Time control --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Availability by time</h2>
                <p class="mt-1 text-xs text-slate-500">Tick a day to limit this item to a time window. Un-ticked days = always available.</p>
                <div class="mt-4 space-y-2">
                    @foreach (\Genie\Shared\Enums\DayOfWeek::cases() as $day)
                        @php($a = $avails->get($day->value))
                        <div class="grid grid-cols-[9rem_auto_auto] items-center gap-3 text-sm">
                            <label class="flex items-center gap-2 text-slate-700">
                                <input type="checkbox" name="availability[{{ $day->value }}][enabled]" value="1" @checked($a) class="h-4 w-4 rounded border-slate-300 text-genie-600 focus:ring-genie-500">
                                {{ $day->label() }}
                            </label>
                            <input type="time" name="availability[{{ $day->value }}][start]" value="{{ $a['start'] ?? '08:00' }}"
                                   class="rounded-lg border border-slate-200 px-2 py-1 shadow-sm focus:border-genie-500 focus:outline-none">
                            <input type="time" name="availability[{{ $day->value }}][end]" value="{{ $a['end'] ?? '22:00' }}"
                                   class="rounded-lg border border-slate-200 px-2 py-1 shadow-sm focus:border-genie-500 focus:outline-none">
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Store control --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Availability by store</h2>
                <p class="mt-1 text-xs text-slate-500">Un-tick a store to hide this item there. New items default to available everywhere.</p>
                @php($overrides = $itemData['storeOverrides'] ?? [])
                <div class="mt-4 space-y-2">
                    @forelse ($stores as $store)
                        {{-- Available unless an override explicitly set it false. On create ($overrides empty) => checked. --}}
                        @php($checked = ! array_key_exists($store->id, $overrides) || $overrides[$store->id] === true)
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="store_available[{{ $store->id }}]" value="1" @checked($checked) class="h-4 w-4 rounded border-slate-300 text-genie-600 focus:ring-genie-500">
                            {{ $store->name }} <span class="text-xs text-slate-400">({{ $store->code }}@if($store->tier !== null) · tier {{ $store->tier }}@endif)</span>
                        </label>
                    @empty
                        <p class="text-sm text-slate-400">No stores yet. Create stores to control per-store availability.</p>
                    @endforelse
                </div>
            </section>
            </div>
            </div>

            <div class="flex items-center justify-between">
                @if ($isEdit)
                    <button form="delete-item" class="text-sm font-medium text-red-600 hover:text-red-700">Delete item</button>
                @else<span></span>@endif
                <button type="submit" class="inline-flex items-center justify-center rounded-full bg-genie-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
                    {{ $isEdit ? 'Save item' : 'Create item' }}
                </button>
            </div>
        </form>

        @if ($isEdit)
            <form id="delete-item" method="POST" action="{{ route('portal.menus.categories.items.destroy', [$menu->id, $category->id, $item->id]) }}" class="hidden" onsubmit="return confirm('Delete this item?');">@csrf @method('DELETE')</form>
        @endif
    </div>

    {{-- Existing data for edit mode (empty on create) --}}
    <script>
        window.ITEM_DATA = @json([
            'currency' => $currency,
            'groups' => $itemData['groups'] ?? [],
        ]);
    </script>
    @vite(['resources/js/menu-item-form.js'])
@endsection
