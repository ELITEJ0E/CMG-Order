@extends('layouts.app')

@php
    use Genie\Shared\Enums\ServiceType;
    use Genie\Shared\Enums\DayOfWeek;
    $isEdit = $store->exists;
    // Service types this business supports — the set the store can pick from.
    $businessTypes = collect(ServiceType::cases())
        ->filter(fn ($t) => in_array($t->value, $businessServiceTypes, true));
    $defaultStart = '08:00';
    $defaultEnd = '22:00';

    // Sections (left nav + page order) and the form fields each one owns, so the
    // nav can flag the section that has a validation error.
    $sections = [
        'details' => ['label' => 'Store details', 'icon' => 'M3 9l1-5h16l1 5M4 9v11h16V9M9 20v-6h6v6', 'fields' => ['store_id', 'code', 'name', 'phone_no', 'tier']],
        'location' => ['label' => 'Location & image', 'icon' => 'M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 'fields' => ['address', 'latitude', 'longitude', 'image']],
        'status' => ['label' => 'Status', 'icon' => 'M5 12.5l4.5 4.5L19 7.5', 'fields' => ['status', 'receive_order']],
        'taxes' => ['label' => 'Taxes', 'icon' => 'M19 5L5 19M7.5 9a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zM16.5 18a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z', 'fields' => ['tax_1', 'tax_2', 'tax_3', 'tax_1_applicable', 'tax_2_applicable', 'tax_3_applicable']],
        'service' => ['label' => 'Service types & hours', 'icon' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2', 'fields' => ['service_types', 'hours']],
        'payments' => ['label' => 'Payment channels', 'icon' => 'M3 6.5A1.5 1.5 0 0 1 4.5 5h15A1.5 1.5 0 0 1 21 6.5v11a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5zM3 10h18M7 15h4', 'fields' => ['payment_channels']],
    ];
    if ($isEdit) {
        $sections['danger'] = ['label' => 'Delete store', 'icon' => 'M4 7h16M9 7V4.5h6V7M6.5 7l1 13h9l1-13', 'fields' => []];
    }
    $errorKeys = array_keys($errors->getMessages());
    foreach ($sections as $key => $sec) {
        $sections[$key]['error'] = collect($errorKeys)->contains(
            fn ($k) => collect($sec['fields'])->contains(fn ($f) => $k === $f || str_starts_with($k, $f.'.'))
        );
    }
    $input = 'mt-2 block w-full rounded-xl border border-slate-200 px-4 py-2.5 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30';
@endphp

@section('title', ($isEdit ? 'Edit store' : 'New store').' — Genie Portal')
@section('heading', $isEdit ? 'Edit store' : 'New store')

@section('content')
    <style>
        /* Store form layout. Self-contained (no CSS build needed).
           Wide (>= 1024px): sticky section nav on the left, sections on the right,
           each section = description column + card. Narrow: nav becomes a sticky
           chip bar and sections stack. Save bar sticks to the bottom. */
        .sf { --sf-line: #E2E8F0; --sf-muted: #64748B; --sf-brand: #4F46E5; --sf-brand-soft: #EEF2FF; color: #0F172A; }
        .sf-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1rem; margin-bottom: 1.5rem; }
        .sf-back { display: inline-flex; align-items: center; gap: .25rem; font-size: .875rem; font-weight: 500; color: var(--sf-muted); text-decoration: none; }
        .sf-back:hover { color: #0F172A; }
        .sf-back svg { width: 1rem; height: 1rem; }
        .sf-title { display: flex; align-items: center; gap: .625rem; min-width: 0; }
        .sf-title strong { font-size: 1.125rem; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .sf-chip { flex: none; border-radius: 999px; padding: .1875rem .625rem; font-size: .75rem; font-weight: 600; }
        .sf-chip.on { background: #ECFDF5; color: #047857; }
        .sf-chip.off { background: #F1F5F9; color: #475569; }
        .sf-chip.warn { background: #FFFBEB; color: #B45309; }

        .sf-layout { display: grid; gap: 1.5rem; align-items: start; }
        .sf-nav { position: sticky; top: 0; z-index: 5; display: flex; gap: .375rem; overflow-x: auto; margin: 0 -1.5rem; padding: .625rem 1.5rem;
                  background: rgba(248, 250, 252, .92); backdrop-filter: blur(6px); border-bottom: 1px solid var(--sf-line); scrollbar-width: none; }
        .sf-nav::-webkit-scrollbar { display: none; }
        .sf-nav a { position: relative; flex: none; display: inline-flex; align-items: center; gap: .5rem; padding: .4375rem .75rem; border-radius: .625rem;
                    font-size: .8125rem; font-weight: 600; color: #475569; text-decoration: none; white-space: nowrap; }
        .sf-nav a svg { flex: none; width: 1rem; height: 1rem; }
        .sf-nav a:hover { background: #F1F5F9; color: #0F172A; }
        .sf-nav a.is-active { background: var(--sf-brand-soft); color: var(--sf-brand); }
        .sf-nav a .sf-dot { width: .5rem; height: .5rem; border-radius: 999px; background: #DC2626; }
        .sf-nav a.is-danger { color: #B91C1C; }
        .sf-nav-label { display: none; }

        .sf-main { min-width: 0; display: grid; gap: 1.5rem; }
        .sf-sec { display: grid; gap: .75rem 2rem; scroll-margin-top: 4.5rem; }
        .sf-sec + .sf-sec { padding-top: 1.5rem; border-top: 1px solid var(--sf-line); }
        .sf-desc h2 { margin: 0; font-size: .9375rem; font-weight: 600; }
        .sf-desc p { margin: .25rem 0 0; font-size: .8125rem; line-height: 1.5; color: var(--sf-muted); }
        .sf-desc .sf-err-note { color: #B91C1C; font-weight: 600; }
        .sf-card { min-width: 0; border: 1px solid var(--sf-line); border-radius: 1rem; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.05); padding: 1.25rem; }
        .sf-card.danger { border-color: #FECACA; }

        .sf-grid { display: grid; gap: 1.25rem; }
        @media (min-width: 640px) { .sf-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .sf-full { grid-column: 1 / -1; } }
        .sf-hint { margin: .375rem 0 0; font-size: .75rem; color: #94A3B8; }
        .sf-field-err { margin: .375rem 0 0; font-size: .75rem; font-weight: 600; color: #B91C1C; }

        /* Switch rows (status, taxes) */
        .sf-switch-row { display: flex; align-items: center; gap: 1rem; padding: .75rem 0; }
        .sf-switch-row + .sf-switch-row { border-top: 1px solid #F1F5F9; }
        .sf-switch-row:first-child { padding-top: 0; }
        .sf-switch-row:last-child { padding-bottom: 0; }
        .sf-switch-row > div { flex: 1; min-width: 0; }
        .sf-switch-row strong { display: block; font-size: .875rem; font-weight: 600; }
        .sf-switch-row span.sf-sub { display: block; margin-top: .125rem; font-size: .75rem; color: var(--sf-muted); }
        .sf-sw { position: relative; flex: none; display: inline-flex; cursor: pointer; }
        .sf-sw input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .sf-sw span { position: relative; width: 2.75rem; height: 1.5rem; border-radius: 999px; background: #CBD5E1; transition: background .15s; }
        .sf-sw span::after { content: ''; position: absolute; top: .1875rem; left: .1875rem; width: 1.125rem; height: 1.125rem; border-radius: 999px; background: #fff;
                             box-shadow: 0 1px 2px rgba(0,0,0,.25); transition: transform .15s; }
        .sf-sw input:checked + span { background: var(--sf-brand); }
        .sf-sw input:checked + span::after { transform: translateX(1.25rem); }
        .sf-sw input:focus-visible + span { outline: 2px solid #6366F1; outline-offset: 2px; }
        .sf-rate { flex: none; display: inline-flex; align-items: center; gap: .375rem; }
        .sf-rate input { width: 6.5rem; border: 1px solid var(--sf-line); border-radius: .625rem; padding: .4375rem .625rem; font: inherit; font-size: .875rem; text-align: right; }
        .sf-rate input:disabled { background: #F8FAFC; color: #94A3B8; }
        .sf-rate small { font-size: .875rem; color: #94A3B8; }

        /* Service types + hours */
        .sf-pills { display: flex; flex-wrap: wrap; gap: .5rem; }
        .sf-hours { margin-top: 1rem; display: grid; gap: .75rem; }
        .sf-hours-block { border: 1px solid #F1F5F9; border-radius: .875rem; padding: .875rem 1rem; }
        .sf-hours-h { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .5rem; }
        .sf-hours-h h3 { margin: 0; font-size: .875rem; font-weight: 600; }
        .sf-copy { border: 0; background: none; padding: 0; font: inherit; font-size: .75rem; font-weight: 600; color: var(--sf-brand); cursor: pointer; }
        .sf-day { display: grid; grid-template-columns: 6.5rem auto auto 1fr; align-items: center; gap: .5rem .75rem; padding: .3125rem 0; font-size: .875rem; }
        .sf-day input[type="time"] { border: 1px solid var(--sf-line); border-radius: .5rem; padding: .25rem .5rem; font: inherit; font-size: .8125rem; }
        .sf-day input[type="time"]:disabled { background: #F8FAFC; color: #CBD5E1; }
        .sf-day label { display: inline-flex; align-items: center; gap: .375rem; font-size: .75rem; color: var(--sf-muted); }
        .sf-day.is-closed > span { color: #94A3B8; }
        @media (max-width: 520px) { .sf-day { grid-template-columns: 1fr 1fr; } .sf-day > span { grid-column: 1 / -1; } }

        /* Save bar */
        .sf-bar { position: sticky; bottom: 0; z-index: 6; display: flex; align-items: center; justify-content: flex-end; gap: .75rem; margin: 0 -1.5rem -1.5rem;
                  padding: .875rem 1.5rem; background: #fff; border-top: 1px solid var(--sf-line); box-shadow: 0 -4px 12px rgba(15,23,42,.04); }
        .sf-dirty { margin-right: auto; display: inline-flex; align-items: center; gap: .5rem; font-size: .8125rem; color: var(--sf-muted); }
        .sf-dirty::before { content: ''; width: .5rem; height: .5rem; border-radius: 999px; background: #F59E0B; }
        .sf-btn { display: inline-flex; align-items: center; justify-content: center; border: 0; border-radius: 999px; padding: .625rem 1.5rem; font: inherit;
                  font-size: .875rem; font-weight: 600; cursor: pointer; text-decoration: none; }
        .sf-btn.primary { background: var(--sf-brand); color: #fff; box-shadow: 0 1px 2px rgba(79,70,229,.3); }
        .sf-btn.primary:hover { background: #4338CA; }
        .sf-btn.ghost { background: #fff; color: #334155; border: 1px solid var(--sf-line); }
        .sf-btn.danger { background: #fff; color: #B91C1C; border: 1px solid #FECACA; }
        .sf-btn.danger:hover { background: #FEF2F2; }

        @media (min-width: 1024px) {
            .sf-layout { grid-template-columns: 13.5rem minmax(0, 1fr); gap: 2rem; }
            .sf-nav { top: 1.5rem; flex-direction: column; gap: .125rem; overflow: visible; margin: 0; padding: 0; background: none; backdrop-filter: none; border: 0; }
            .sf-nav-label { display: block; margin: 0 0 .5rem .75rem; font-size: .6875rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #94A3B8; }
            .sf-nav a { padding: .5625rem .75rem; }
            .sf-nav a .sf-dot { margin-left: auto; }
            .sf-sec { scroll-margin-top: 1.5rem; }
            .sf-bar { margin: 0 -1.5rem -1.5rem calc(-1.5rem - 15.5rem); padding-left: calc(1.5rem + 15.5rem); }
        }
        @media (min-width: 1280px) {
            .sf-sec { grid-template-columns: 16rem minmax(0, 1fr); }
        }
    </style>

    <div class="sf">
        <div class="sf-top">
            <div class="sf-title">
                <a href="{{ route('portal.stores.index') }}" class="sf-back" aria-label="Back to stores">
                    <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02z" clip-rule="evenodd"/></svg>
                    Stores
                </a>
                @if ($isEdit)
                    <span style="color:#CBD5E1">/</span>
                    <strong>{{ $store->name }}</strong>
                    <span class="sf-chip {{ $store->status ? 'on' : 'off' }}">{{ $store->status ? 'Active' : 'Inactive' }}</span>
                    @if ($store->status && ! $store->receive_order)
                        <span class="sf-chip warn">Not receiving orders</span>
                    @endif
                @endif
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <p style="margin:0 0 .25rem;font-weight:600">Please fix {{ $errors->count() === 1 ? 'this' : 'these' }} before saving:</p>
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="sf-layout">
            {{-- Section nav --}}
            <nav class="sf-nav" aria-label="Store sections" id="sf-nav">
                <p class="sf-nav-label">On this page</p>
                @foreach ($sections as $key => $sec)
                    <a href="#sf-{{ $key }}" data-sf-link="{{ $key }}" @class(['is-danger' => $key === 'danger'])>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $sec['icon'] }}"/></svg>
                        {{ $sec['label'] }}
                        @if ($sec['error'])<span class="sf-dot" title="Has errors"></span>@endif
                    </a>
                @endforeach
            </nav>

            <form method="POST" id="sf-form"
                  action="{{ $isEdit ? route('portal.stores.update', $store->id) : route('portal.stores.store') }}"
                  enctype="multipart/form-data" class="sf-main">
                @csrf
                @if ($isEdit) @method('PUT') @endif

                {{-- 1. Store details --}}
                <section class="sf-sec" id="sf-details" data-sf-section="details">
                    <div class="sf-desc">
                        <h2>Store details</h2>
                        <p>How this store is identified in the portal, the mini program and reports.</p>
                        @if ($sections['details']['error'])<p class="sf-err-note">Has errors</p>@endif
                    </div>
                    <div class="sf-card">
                        <div class="sf-grid">
                            <div>
                                <label for="store_id" class="block text-sm font-medium text-slate-700">Store ID</label>
                                <input id="store_id" name="store_id" value="{{ old('store_id', $store->store_id) }}" required class="{{ $input }}" placeholder="e.g. 1001">
                                @error('store_id')<p class="sf-field-err">{{ $message }}</p>@else<p class="sf-hint">Your own identifier for this store. Used in QR codes.</p>@enderror
                            </div>
                            <div>
                                <label for="code" class="block text-sm font-medium text-slate-700">Code</label>
                                <input id="code" name="code" value="{{ old('code', $store->code) }}" required class="{{ $input }}" placeholder="ST-001">
                                @error('code')<p class="sf-field-err">{{ $message }}</p>@enderror
                            </div>
                            <div class="sf-full">
                                <label for="name" class="block text-sm font-medium text-slate-700">Name</label>
                                <input id="name" name="name" value="{{ old('name', $store->name) }}" required class="{{ $input }}" placeholder="Downtown Branch">
                                @error('name')<p class="sf-field-err">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="phone_no" class="block text-sm font-medium text-slate-700">Phone</label>
                                <input id="phone_no" name="phone_no" value="{{ old('phone_no', $store->phone_no) }}" class="{{ $input }}">
                                @error('phone_no')<p class="sf-field-err">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="tier" class="block text-sm font-medium text-slate-700">Tier</label>
                                <input id="tier" name="tier" type="number" min="0" step="1" value="{{ old('tier', $store->tier) }}" class="{{ $input }}" placeholder="e.g. 1">
                                @error('tier')<p class="sf-field-err">{{ $message }}</p>@else<p class="sf-hint">Menus are assigned to tiers.</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Currency</label>
                                <input type="text" value="{{ $currentBusiness->currency ?? 'MYR' }}" disabled
                                       class="mt-2 block w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-slate-500 shadow-sm">
                                <p class="sf-hint">Inherited from business settings.</p>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- 2. Location & image --}}
                <section class="sf-sec" id="sf-location" data-sf-section="location">
                    <div class="sf-desc">
                        <h2>Location &amp; image</h2>
                        <p>Shown to customers when they pick a store.</p>
                        @if ($sections['location']['error'])<p class="sf-err-note">Has errors</p>@endif
                    </div>
                    <div class="sf-card">
                        <div class="sf-grid">
                            <div class="sf-full">
                                <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
                                <input id="address" name="address" value="{{ old('address', $store->address) }}" class="{{ $input }}">
                                @error('address')<p class="sf-field-err">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="latitude" class="block text-sm font-medium text-slate-700">Latitude</label>
                                <input id="latitude" name="latitude" value="{{ old('latitude', $store->latitude) }}" type="number" step="any" class="{{ $input }}" placeholder="3.1466">
                                @error('latitude')<p class="sf-field-err">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="longitude" class="block text-sm font-medium text-slate-700">Longitude</label>
                                <input id="longitude" name="longitude" value="{{ old('longitude', $store->longitude) }}" type="number" step="any" class="{{ $input }}" placeholder="101.7108">
                                @error('longitude')<p class="sf-field-err">{{ $message }}</p>@enderror
                            </div>
                            <div class="sf-full">
                                <label for="image" class="block text-sm font-medium text-slate-700">Store image</label>
                                @if ($store->image)
                                    <p class="sf-hint">Current: {{ $store->image }}</p>
                                @endif
                                <input id="image" name="image" type="file" accept="image/*"
                                       class="mt-2 block w-full text-sm text-slate-600 file:mr-4 file:rounded-full file:border-0 file:bg-genie-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-genie-700 hover:file:bg-genie-100">
                                @error('image')<p class="sf-field-err">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                </section>

                {{-- 3. Status --}}
                <section class="sf-sec" id="sf-status" data-sf-section="status">
                    <div class="sf-desc">
                        <h2>Status</h2>
                        <p>Pause orders without hiding the store, or deactivate it completely.</p>
                    </div>
                    <div class="sf-card">
                        <div class="sf-switch-row">
                            <div>
                                <strong>Active</strong>
                                <span class="sf-sub">Inactive stores are hidden from the mini program.</span>
                            </div>
                            <label class="sf-sw">
                                <input type="checkbox" name="status" value="1" @checked(old('status', $store->status)) aria-label="Active">
                                <span aria-hidden="true"></span>
                            </label>
                        </div>
                        <div class="sf-switch-row">
                            <div>
                                <strong>Receiving orders</strong>
                                <span class="sf-sub">Turn off to show the menu but stop new orders, e.g. when the kitchen is busy.</span>
                            </div>
                            <label class="sf-sw">
                                <input type="checkbox" name="receive_order" value="1" @checked(old('receive_order', $store->receive_order)) aria-label="Receiving orders">
                                <span aria-hidden="true"></span>
                            </label>
                        </div>
                    </div>
                </section>

                {{-- 4. Taxes --}}
                <section class="sf-sec" id="sf-taxes" data-sf-section="taxes">
                    <div class="sf-desc">
                        <h2>Taxes</h2>
                        <p>Added to the order at checkout as a % of the subtotal. Only switched-on charges apply.</p>
                        @if ($sections['taxes']['error'])<p class="sf-err-note">Has errors</p>@endif
                    </div>
                    <div class="sf-card">
                        @foreach ([1 => ['SST', 'Sales and service tax.'], 2 => ['Service Charge', 'Usually 10% for dine-in restaurants.'], 3 => ['Tax 3', 'Any other charge.']] as $i => [$taxName, $taxHint])
                            @php($taxOn = (bool) old("tax_{$i}_applicable", $store->{"tax_{$i}_applicable"}))
                            <div class="sf-switch-row" data-sf-tax>
                                <label class="sf-sw">
                                    <input type="checkbox" name="tax_{{ $i }}_applicable" value="1" @checked($taxOn) aria-label="Apply {{ $taxName }}">
                                    <span aria-hidden="true"></span>
                                </label>
                                <div>
                                    <strong>{{ $taxName }}</strong>
                                    <span class="sf-sub">{{ $taxHint }}</span>
                                    @error("tax_{$i}")<p class="sf-field-err">{{ $message }}</p>@enderror
                                </div>
                                <span class="sf-rate">
                                    <input name="tax_{{ $i }}" type="number" step="0.0001" min="0" max="100" aria-label="{{ $taxName }} rate"
                                           value="{{ old("tax_{$i}", $store->{"tax_{$i}"}) }}" placeholder="0">
                                    <small>%</small>
                                </span>
                            </div>
                        @endforeach
                    </div>
                </section>

                {{-- 5. Service types + hours — limited to the BUSINESS's configured types --}}
                <section class="sf-sec" id="sf-service" data-sf-section="service">
                    <div class="sf-desc">
                        <h2>Service types &amp; hours</h2>
                        <p>Pick from the services your business offers. Each has its own opening hours per day.</p>
                        @if ($sections['service']['error'])<p class="sf-err-note">Has errors</p>@endif
                    </div>
                    <div class="sf-card" id="service-section">
                        @if ($businessTypes->isEmpty())
                            <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
                                No service types configured for this business yet.
                                <a href="{{ route('portal.settings') }}" class="font-medium text-genie-600 hover:text-genie-700">Set them in Settings</a>
                                to enable them here.
                            </div>
                        @else
                            <div class="sf-pills">
                                @foreach ($businessTypes as $type)
                                    @php($checked = in_array($type->value, old('service_types', $enabledServiceTypes), true))
                                    <label class="service-type-toggle cursor-pointer rounded-full border px-4 py-1.5 text-sm font-medium transition {{ $checked ? 'border-genie-500 bg-genie-50 text-genie-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                                        <input type="checkbox" name="service_types[]" value="{{ $type->value }}" class="hidden" data-type="{{ $type->value }}" @checked($checked)>
                                        {{ $type->label() }}
                                    </label>
                                @endforeach
                            </div>
                            <p class="sf-hint" id="sf-no-types" @if (! empty(old('service_types', $enabledServiceTypes))) hidden @endif>Switch on at least one service type so customers can order.</p>
                        @endif

                        <div class="sf-hours">
                            @foreach ($businessTypes as $type)
                                @php($enabled = in_array($type->value, old('service_types', $enabledServiceTypes), true))
                                <div class="service-hours sf-hours-block {{ $enabled ? '' : 'hidden' }}" data-type="{{ $type->value }}">
                                    <div class="sf-hours-h">
                                        <h3>{{ $type->label() }} hours</h3>
                                        <button type="button" class="sf-copy" data-sf-copy>Copy first day to all</button>
                                    </div>
                                    @foreach (DayOfWeek::cases() as $day)
                                        @php($h = old("hours.{$type->value}.{$day->value}", $hours[$type->value][$day->value] ?? []))
                                        <div class="sf-day {{ ! empty($h['closed']) ? 'is-closed' : '' }}" data-sf-day>
                                            <span>{{ $day->label() }}</span>
                                            <input type="time" name="hours[{{ $type->value }}][{{ $day->value }}][start]" aria-label="{{ $type->label() }} {{ $day->label() }} opens"
                                                   value="{{ ($h['start'] ?? '') !== '' ? $h['start'] : $defaultStart }}" @disabled(! empty($h['closed']))>
                                            <input type="time" name="hours[{{ $type->value }}][{{ $day->value }}][end]" aria-label="{{ $type->label() }} {{ $day->label() }} closes"
                                                   value="{{ ($h['end'] ?? '') !== '' ? $h['end'] : $defaultEnd }}" @disabled(! empty($h['closed']))>
                                            <label>
                                                <input type="checkbox" name="hours[{{ $type->value }}][{{ $day->value }}][closed]" value="1" @checked(! empty($h['closed']))
                                                       class="h-4 w-4 rounded border-slate-300 text-genie-600 focus:ring-genie-500">
                                                Closed
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

                {{-- 6. Payment channels: the business list, which this store can narrow --}}
                {{-- Payment channel icons. Kept as a one-line php directive: this view uses the inline form elsewhere, and mixing in a php/endphp block breaks Blade's parsing. --}}
                @php($pcIcons = ['card' => 'M3 6.5A1.5 1.5 0 0 1 4.5 5h15A1.5 1.5 0 0 1 21 6.5v11a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5zM3 10h18M7 15h4', 'phone' => 'M8 3h8a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM11 18h2', 'bank' => 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18', 'qr' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2M14 18h2M18 18h2v2', 'wallet' => 'M4 7.5A2.5 2.5 0 0 1 6.5 5H18v3M4 7.5V17a2 2 0 0 0 2 2h14V8H6.5A2.5 2.5 0 0 1 4 7.5zM16 13.5h1', 'cash' => 'M3 7h18v10H3zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM6 10v4M18 10v4'])
                <section class="sf-sec" id="sf-payments" data-sf-section="payments">
                    <div class="sf-desc">
                        <h2>Payment channels</h2>
                        <p>Payment methods customers can use at this store. Only channels switched on for the business are listed.</p>
                        @if ($sections['payments']['error'])<p class="sf-err-note">Has errors</p>@endif
                    </div>
                    <div class="sf-card" id="payment-channels-section">
                        @if ($paymentChannels === [])
                            <p class="sf-hint" style="margin:0">No payment channels are switched on for the business yet — set them up in
                                <a href="{{ route('portal.settings.payments') }}" style="font-weight:600;color:#4F46E5;text-decoration:none">Settings → Payment Channels</a>.</p>
                        @else
                            <div class="sf-switch-row" style="padding-top:0">
                                <div><strong data-spc-count>{{ collect($paymentChannels)->where('enabled', true)->count() }} of {{ count($paymentChannels) }} on</strong></div>
                            </div>
                            <div data-spc>
                                @foreach ($paymentChannels as ['channel' => $pc, 'enabled' => $pcOn])
                                    <div class="sf-switch-row {{ $pcOn ? '' : 'is-off' }}" data-spc-row>
                                        <span class="spc-icon" aria-hidden="true" style="flex:none;display:inline-flex;align-items:center;justify-content:center;width:2.25rem;height:2.25rem;border-radius:.625rem;background:#F1F5F9;color:#334155">
                                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $pcIcons[$pc->icon()] }}"/></svg>
                                        </span>
                                        <div>
                                            <strong>{{ $pc->label() }}</strong>
                                            <span class="sf-sub">{{ $pc->hint() }}</span>
                                        </div>
                                        <label class="sf-sw">
                                            <input type="hidden" name="payment_channels[{{ $pc->value }}]" value="0">
                                            <input type="checkbox" name="payment_channels[{{ $pc->value }}]" value="1" @checked($pcOn) aria-label="Offer {{ $pc->label() }} at this store">
                                            <span aria-hidden="true"></span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            @error('payment_channels')<p class="sf-field-err">{{ $message }}</p>@enderror
                            <p class="sf-field-err" data-spc-none hidden>Keep at least one payment channel on.</p>
                            @if ($businessOffChannels !== [])
                                <p class="sf-hint">Off for the whole business: {{ implode(', ', array_map(fn ($c) => $c->label(), $businessOffChannels)) }}.
                                    <a href="{{ route('portal.settings.payments') }}" style="font-weight:600;color:#4F46E5;text-decoration:none">Change in Payment Channels</a></p>
                            @endif
                        @endif
                    </div>
                </section>

                @if ($isEdit)
                    {{-- 7. Delete --}}
                    <section class="sf-sec" id="sf-danger" data-sf-section="danger">
                        <div class="sf-desc">
                            <h2>Delete store</h2>
                            <p>Removes the store from the portal and the mini program. It can be restored later.</p>
                        </div>
                        <div class="sf-card danger" style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
                            <p style="margin:0;font-size:.875rem;color:#334155">Delete <strong>{{ $store->name }}</strong>?</p>
                            <button form="delete-store" class="sf-btn danger">Delete store</button>
                        </div>
                    </section>
                @endif

                {{-- Sticky save bar --}}
                <div class="sf-bar">
                    <span class="sf-dirty" id="sf-dirty" hidden>Unsaved changes</span>
                    <a href="{{ route('portal.stores.index') }}" class="sf-btn ghost">Cancel</a>
                    <button type="submit" class="sf-btn primary">{{ $isEdit ? 'Save store' : 'Create store' }}</button>
                </div>
            </form>
        </div>

        @if ($isEdit)
            <form id="delete-store" method="POST" action="{{ route('portal.stores.destroy', $store->id) }}" class="hidden"
                  onsubmit="return confirm('Delete this store? It can be restored later.');">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>

    <script>
        (function () {
            const form = document.getElementById('sf-form');

            // Service-type pills: show/hide the matching hours block.
            const noTypes = document.getElementById('sf-no-types');
            const syncTypes = () => { if (noTypes) noTypes.hidden = !!form.querySelector('.service-type-toggle input:checked'); };
            document.querySelectorAll('.service-type-toggle input[type=checkbox]').forEach((cb) => {
                cb.addEventListener('change', () => {
                    const label = cb.closest('.service-type-toggle');
                    const block = document.querySelector(`.service-hours[data-type="${cb.dataset.type}"]`);
                    label.classList.toggle('border-genie-500', cb.checked);
                    label.classList.toggle('bg-genie-50', cb.checked);
                    label.classList.toggle('text-genie-700', cb.checked);
                    label.classList.toggle('border-slate-200', !cb.checked);
                    label.classList.toggle('text-slate-600', !cb.checked);
                    block?.classList.toggle('hidden', !cb.checked);
                    syncTypes();
                });
            });

            // Hours: "Closed" disables the times; "Copy first day to all".
            // (Disabled time inputs aren't submitted; closed days don't need them.)
            const syncDay = (row) => {
                const closed = row.querySelector('input[type=checkbox]').checked;
                row.classList.toggle('is-closed', closed);
                row.querySelectorAll('input[type=time]').forEach((t) => { t.disabled = closed; });
            };
            document.querySelectorAll('[data-sf-day]').forEach((row) => {
                row.querySelector('input[type=checkbox]').addEventListener('change', () => syncDay(row));
            });
            document.querySelectorAll('[data-sf-copy]').forEach((btn) => btn.addEventListener('click', () => {
                const rows = Array.from(btn.closest('.sf-hours-block').querySelectorAll('[data-sf-day]'));
                const [first, ...rest] = rows;
                const [s, e] = first.querySelectorAll('input[type=time]');
                const closed = first.querySelector('input[type=checkbox]').checked;
                rest.forEach((r) => {
                    const [rs, re] = r.querySelectorAll('input[type=time]');
                    rs.value = s.value; re.value = e.value;
                    r.querySelector('input[type=checkbox]').checked = closed;
                    syncDay(r);
                });
                btn.textContent = 'Copied ✓';
                setTimeout(() => { btn.textContent = 'Copy first day to all'; }, 1500);
                markDirty();
            }));

            // Taxes: the rate is only editable while the charge is switched on.
            document.querySelectorAll('[data-sf-tax]').forEach((row) => {
                const sw = row.querySelector('.sf-sw input');
                const rate = row.querySelector('.sf-rate input');
                const sync = () => { rate.readOnly = !sw.checked; rate.style.opacity = sw.checked ? '1' : '.5'; };
                sw.addEventListener('change', sync);
                sync();
            });

            // Payment channels: live count, at least one on.
            const pcList = document.querySelector('[data-spc]');
            const pcBoxes = pcList ? pcList.querySelectorAll('input[type="checkbox"]') : [];
            const syncPc = () => {
                let on = 0;
                pcBoxes.forEach((b) => { b.closest('[data-spc-row]').style.opacity = b.checked ? '1' : '.55'; if (b.checked) on++; });
                const count = document.querySelector('[data-spc-count]');
                if (count) count.textContent = `${on} of ${pcBoxes.length} on`;
                const none = document.querySelector('[data-spc-none]');
                if (none) none.hidden = on > 0;
                return on;
            };
            pcBoxes.forEach((b) => b.addEventListener('change', syncPc));
            syncPc();

            // Unsaved-changes hint + leave warning.
            let dirty = false;
            const dirtyEl = document.getElementById('sf-dirty');
            function markDirty() { dirty = true; dirtyEl.hidden = false; }
            form.addEventListener('input', markDirty);
            form.addEventListener('change', markDirty);
            window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

            form.addEventListener('submit', (e) => {
                if (pcBoxes.length && syncPc() === 0) {
                    e.preventDefault();
                    document.getElementById('sf-payments').scrollIntoView({ behavior: 'smooth', block: 'start' });
                    return;
                }
                dirty = false;
                // Send closed days' times too (disabled inputs aren't posted).
                form.querySelectorAll('input[type=time]:disabled').forEach((t) => { t.disabled = false; t.readOnly = true; });
            });

            // Section nav: highlight the section in view; smooth scroll on click.
            const links = Array.from(document.querySelectorAll('[data-sf-link]'));
            const setActive = (key) => links.forEach((a) => a.classList.toggle('is-active', a.dataset.sfLink === key));
            links.forEach((a) => a.addEventListener('click', (e) => {
                const target = document.getElementById(`sf-${a.dataset.sfLink}`);
                if (!target) return;
                e.preventDefault();
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                setActive(a.dataset.sfLink);
                history.replaceState(null, '', `#sf-${a.dataset.sfLink}`);
            }));
            const sections = Array.from(document.querySelectorAll('[data-sf-section]'));
            const onScroll = () => {
                let current = sections[0]?.dataset.sfSection;
                for (const s of sections) { if (s.getBoundingClientRect().top < 140) current = s.dataset.sfSection; }
                if ((window.innerHeight + window.scrollY) >= document.documentElement.scrollHeight - 4) current = sections[sections.length - 1]?.dataset.sfSection;
                setActive(current);
            };
            document.addEventListener('scroll', onScroll, { passive: true, capture: true });
            onScroll();

            // After a failed save, jump to the first section with an error.
            const firstErr = document.querySelector('.sf-err-note');
            if (firstErr) firstErr.closest('[data-sf-section]').scrollIntoView({ block: 'start' });
        })();
    </script>
@endsection
