<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Genie Portal')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /* Page layout helpers (self-contained, no CSS build needed).
           .pw       page content uses the full width of the content area
           .pw-cols  two columns on wide screens (>= 1280px), one column below
           .pw-col   a stacked column inside .pw-cols
           .pw-span  an item that spans both columns (e.g. the Save row) */
        .pw { width: 100%; }
        .pw-cols { display: grid; gap: 1.5rem; align-items: start; }
        .pw-col { display: grid; gap: 1.5rem; align-content: start; min-width: 0; }
        .pw-cols > *, .pw-col > * { min-width: 0; margin-top: 0 !important; margin-bottom: 0 !important; }
        @media (min-width: 1280px) {
            .pw-cols { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .pw-span { grid-column: 1 / -1; }
        }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <div class="flex min-h-screen">
        {{-- Sidebar --}}
        <aside class="hidden w-64 flex-col border-r border-slate-200 bg-white lg:flex">
            <div class="flex h-16 items-center gap-2 border-b border-slate-100 px-6">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-genie-500 to-genie-700 text-white shadow-sm shadow-genie-500/30">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-5 w-5">
                        <path d="M12 2 9.5 9.5 2 12l7.5 2.5L12 22l2.5-7.5L22 12l-7.5-2.5z"/>
                    </svg>
                </span>
                <span class="font-semibold tracking-tight">Genie <span class="text-slate-400">Portal</span></span>
            </div>

            @php
                // Settings submenu: general business settings + one page per policy.
                $settingsChildren = array_merge(
                    [['label' => 'Business Settings', 'url' => route('portal.settings'), 'active' => request()->routeIs('portal.settings', 'portal.settings.update')]],
                    array_map(fn (\Genie\Shared\Enums\PolicyType $t) => [
                        'label' => $t->label(),
                        'url' => route('portal.settings.policies.edit', $t->slug()),
                        'active' => request()->routeIs('portal.settings.policies.*') && request()->route('policy') === $t->slug(),
                    ], \Genie\Shared\Enums\PolicyType::cases()),
                    [['label' => 'Rewards', 'url' => route('portal.settings.rewards'), 'active' => request()->routeIs('portal.settings.rewards*')]],
                    [['label' => 'Payment Gateway', 'url' => route('portal.settings.gateway'), 'active' => request()->routeIs('portal.settings.gateway*')]],
                    [['label' => 'Payment Channels', 'url' => route('portal.settings.payments'), 'active' => request()->routeIs('portal.settings.payments*')]],
                    [['label' => 'QR Generator', 'url' => route('portal.settings.qr'), 'active' => request()->routeIs('portal.settings.qr')]],
                );

                $nav = [
                    ['label' => 'Businesses', 'route' => 'portal.businesses.index', 'active' => request()->routeIs('portal.businesses.*'), 'icon' => 'M4 7h16M4 7v13h16V7M4 7l2-3h12l2 3'],
                    ['label' => 'Stores', 'route' => 'portal.stores.index', 'active' => request()->routeIs('portal.stores.*'), 'icon' => 'M3 9l1-5h16l1 5M4 9v11h16V9M9 20v-6h6v6'],
                    ['label' => 'Orders', 'route' => 'portal.orders.index', 'active' => request()->routeIs('portal.orders.*'), 'icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 12h6M9 16h4'],
                    ['label' => 'Menu', 'route' => 'portal.menus.index', 'active' => request()->routeIs('portal.menus.*'), 'icon' => 'M4 6h16M4 12h16M4 18h10'],
                    ['label' => 'Mini program', 'route' => 'portal.mini.edit', 'active' => request()->routeIs('portal.mini.*'), 'icon' => 'M7 2h10v20H7zM11 18h2'],
                    ['label' => 'Settings', 'route' => 'portal.settings', 'active' => request()->routeIs('portal.settings*'), 'children' => $settingsChildren, 'icon' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z'],
                ];
            @endphp

            <nav class="flex-1 space-y-1 px-3 py-4">
                @foreach ($nav as $item)
                    @if (!empty($item['children']))
                        {{-- Expandable group; open by default while on one of its pages. --}}
                        <details class="group" @if ($item['active']) open @endif>
                            <summary class="flex cursor-pointer list-none items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition [&::-webkit-details-marker]:hidden
                                            {{ $item['active'] ? 'text-genie-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                                    <path d="{{ $item['icon'] }}"/>
                                </svg>
                                <span class="flex-1">{{ $item['label'] }}</span>
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 transition-transform group-open:rotate-180">
                                    <path d="M6 9l6 6 6-6"/>
                                </svg>
                            </summary>
                            <div class="mt-1 space-y-0.5 pl-8">
                                @foreach ($item['children'] as $child)
                                    <a href="{{ $child['url'] }}"
                                       class="block rounded-lg px-3 py-2 text-sm transition
                                              {{ $child['active'] ? 'bg-genie-50 font-medium text-genie-700' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}">
                                        {{ $child['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </details>
                        @continue
                    @endif
                    <a href="{{ route($item['route']) }}"
                       class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                              {{ $item['active'] ? 'bg-genie-50 text-genie-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                            <path d="{{ $item['icon'] }}"/>
                        </svg>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="border-t border-slate-100 p-4">
                <form method="POST" action="{{ route('portal.logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                        </svg>
                        Log out
                    </button>
                </form>
            </div>
        </aside>

        {{-- Main --}}
        <div class="flex min-h-screen flex-1 flex-col">
            <header class="flex h-16 items-center justify-between border-b border-slate-200 bg-white px-6">
                <div class="flex items-center gap-4">
                    <h1 class="text-lg font-semibold text-slate-900">@yield('heading', 'Genie Portal')</h1>

                    {{-- Business switcher --}}
                    @if (($ownerBusinesses ?? collect())->isNotEmpty())
                        <details class="group relative">
                            <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                                <span class="grid h-6 w-6 place-items-center rounded-md bg-genie-100 text-xs font-semibold text-genie-700">
                                    {{ strtoupper(substr(optional($currentBusiness)->name ?? '?', 0, 1)) }}
                                </span>
                                <span class="max-w-40 truncate">{{ optional($currentBusiness)->name ?? 'Select business' }}</span>
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-slate-400 transition group-open:rotate-180">
                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06z" clip-rule="evenodd"/>
                                </svg>
                            </summary>

                            <div class="absolute left-0 z-20 mt-2 w-64 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg">
                                <div class="max-h-72 overflow-y-auto py-1">
                                    @foreach ($ownerBusinesses as $b)
                                        <form method="POST" action="{{ route('portal.businesses.switch') }}">
                                            @csrf
                                            <input type="hidden" name="business_id" value="{{ $b->id }}">
                                            <button type="submit"
                                                    class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm transition hover:bg-slate-50 {{ optional($currentBusiness)->id === $b->id ? 'bg-genie-50/60' : '' }}">
                                                <span class="grid h-7 w-7 flex-none place-items-center rounded-md bg-slate-100 text-xs font-semibold text-slate-600">
                                                    {{ strtoupper(substr($b->name, 0, 1)) }}
                                                </span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block truncate font-medium text-slate-900">{{ $b->name }}</span>
                                                    <span class="block truncate text-xs text-slate-400">mini.genie.app/{{ $b->slug }}</span>
                                                </span>
                                                @if (optional($currentBusiness)->id === $b->id)
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 flex-none text-genie-600">
                                                        <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0l-3.5-3.5a1 1 0 1 1 1.4-1.4l2.8 2.79 6.8-6.79a1 1 0 0 1 1.4 0z" clip-rule="evenodd"/>
                                                    </svg>
                                                @endif
                                            </button>
                                        </form>
                                    @endforeach
                                </div>
                            </div>
                        </details>
                    @endif
                </div>

                <div class="flex items-center gap-3">
                    <span class="text-sm text-slate-500">{{ optional(auth()->user())->name ?? 'Owner' }}</span>
                    <span class="grid h-9 w-9 place-items-center rounded-full bg-genie-100 text-sm font-semibold text-genie-700">
                        {{ strtoupper(substr(optional(auth()->user())->name ?? 'G', 0, 1)) }}
                    </span>
                </div>
            </header>

            @if (session('status'))
                <div class="mx-6 mt-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">
                    {{ session('status') }}
                </div>
            @endif

            <main class="flex-1 p-6">
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
