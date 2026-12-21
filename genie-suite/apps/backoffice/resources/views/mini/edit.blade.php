@extends('layouts.app')

@section('title', 'Mini program — Genie Portal')
@section('heading', 'Mini program')

@section('content')
    @php
        use Genie\Shared\Mini\MiniNavTabs;
        use Genie\Shared\Mini\MiniThemeTokens;

        $tokens = MiniThemeTokens::resolve($draft);
        $logo = ($draft['logo'] ?? null) ? \Illuminate\Support\Facades\Storage::url($draft['logo']) : null;
        $typeIcons = (array) ($draft['service_type_icons'] ?? []);
        $navStored = (array) ($draft['nav_tabs'] ?? []);
        $showServiceTypes = (bool) old('show_service_types', $draft['show_service_types'] ?? true);

        // Editor tabs, grouped by the part of the mini program they change.
        // `screen` = which mini screen the live preview shows for this tab.
        $sections = [
            'theme' => ['label' => 'Theme', 'hint' => 'Colours & logo', 'screen' => 'menu',
                'icon' => 'M12 22a10 10 0 1 1 10-10c0 2.8-2.2 4-4 4h-1.5a1.5 1.5 0 0 0-1.1 2.5A1.5 1.5 0 0 1 14.3 21 10 10 0 0 1 12 22zM7.5 11.5h.01M10.5 7.5h.01M15.5 7.5h.01'],
        ];

        // Which tab owns which form fields — used to flag tabs with validation errors.
        $errorPrefixes = [
            'theme' => ['tokens', 'logo'],
        ];
        $tabErrors = [];
        foreach ($errorPrefixes as $tab => $prefixes) {
            $tabErrors[$tab] = collect($errors->keys())->contains(
                fn ($k) => in_array(\Illuminate\Support\Str::before($k, '.'), $prefixes, true)
            );
        }
        // Open the first tab with an error; otherwise the last-used tab (or Theme).
        $initialTab = array_key_first(array_filter($tabErrors))
            ?? (array_key_exists((string) old('active_tab'), $sections) ? old('active_tab') : 'theme');

        $previewScreens = array_map(fn ($s) => $s['screen'], $sections);

        $fileInput = 'block w-full text-sm text-slate-600 file:mr-3 file:rounded-full file:border-0 file:bg-genie-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-genie-700 hover:file:bg-genie-100';
    @endphp

    <form method="POST" action="{{ route('portal.mini.draft') }}" enctype="multipart/form-data" id="mini-form">
        @csrf
        <input type="hidden" name="active_tab" id="active-tab" value="{{ $initialTab }}">

        {{-- ===== Sticky status + actions bar (always reachable) ===== --}}
        <div class="sticky top-0 z-20 -mx-6 -mt-6 mb-6 border-b border-slate-200 bg-white/95 px-6 py-3 backdrop-blur">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 flex-wrap items-center gap-2 text-sm">
                    @if ($hasUnpublished)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Draft — not live yet
                        </span>
                    @elseif ($config->published_at)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span> Live
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-500">Not published yet</span>
                    @endif
                    <span id="unsaved-pill" class="hidden items-center gap-1.5 rounded-full bg-genie-50 px-3 py-1 text-xs font-medium text-genie-700">
                        Unsaved changes
                    </span>
                    @if ($config->published_at)
                        <span class="text-xs text-slate-400">Published {{ $config->published_at->diffForHumans() }}</span>
                    @endif
                </div>

                <div class="flex flex-none items-center gap-2">
                    <div class="hidden items-center gap-1 rounded-full border border-slate-200 py-1 pl-3 pr-1 md:flex">
                        <code class="max-w-56 truncate text-xs text-slate-500" id="live-url">{{ $liveUrl }}</code>
                        <button type="button" id="copy-live-url" data-url="{{ $liveUrl }}" title="Copy link"
                                class="rounded-full px-2 py-1 text-xs font-semibold text-slate-600 transition hover:bg-slate-100">
                            <span data-copy-label>Copy</span>
                        </button>
                        <a href="{{ $liveUrl }}" target="_blank" rel="noopener" title="Open mini program"
                           class="rounded-full px-2 py-1 text-xs font-semibold text-slate-600 transition hover:bg-slate-100">Open ↗</a>
                    </div>
                    <button type="submit"
                            class="inline-flex items-center justify-center rounded-full border border-slate-200 bg-white px-5 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                        Save draft
                    </button>
                    <button type="submit" formaction="{{ route('portal.mini.publish') }}"
                            class="inline-flex items-center justify-center rounded-full bg-genie-600 px-5 py-2 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
                        Publish
                    </button>
                </div>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                Some changes couldn't be saved. Check the tab marked with a red dot.
            </div>
        @endif

        {{-- Editor (left) + live preview (right), side by side at every width and on
             every tab. Layout uses inline styles so it never depends on which utility
             classes are in the compiled CSS. --}}
        <div style="display: grid; grid-template-columns: minmax(0, 1fr) 20rem; gap: 1.5rem; align-items: start;">
            <div class="min-w-0">
            {{-- ===== Section tabs ===== --}}
            <nav class="mb-6" aria-label="Mini program settings" @if (count($sections) < 2) hidden @endif>
                <ul class="flex gap-1 overflow-x-auto rounded-2xl border border-slate-200 bg-white p-1.5 shadow-sm">
                    @foreach ($sections as $key => $s)
                        <li class="flex-none">
                            <a href="#{{ $key }}" data-tab-link="{{ $key }}" title="{{ $s['hint'] }}"
                               class="group flex items-center gap-2 whitespace-nowrap rounded-xl px-3 py-2 text-sm transition">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 flex-none">
                                    <path d="{{ $s['icon'] }}"/>
                                </svg>
                                <span class="min-w-0">
                                    <span class="flex items-center gap-1.5 font-medium">
                                        {{ $s['label'] }}
                                        @if ($tabErrors[$key])<span class="h-2 w-2 rounded-full bg-red-500" title="Has errors"></span>@endif
                                    </span>
                                    <span class="hidden truncate text-xs text-slate-400 2xl:block">{{ $s['hint'] }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            {{-- ===== Panels (one visible at a time; all part of the same form) ===== --}}
            <div class="min-w-0">

                {{-- ---------- Theme ---------- --}}
                <div data-tab-panel="theme" class="space-y-6">
                    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h2 class="text-sm font-semibold text-slate-900">Colours</h2>
                        <p class="mt-1 text-xs text-slate-500">Applied across your whole mini program. The layout itself is managed by Genie.</p>
                        <div class="mt-5 grid gap-3 sm:grid-cols-2">
                            @foreach (MiniThemeTokens::TOKENS as $key => $meta)
                                <label for="token_{{ $key }}" class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-100 px-3 py-2.5 hover:border-slate-200">
                                    <span class="text-sm font-medium text-slate-700">{{ $meta['label'] }}</span>
                                    <span class="flex items-center gap-2">
                                        <span class="font-mono text-xs text-slate-400" data-token-label="{{ $key }}">{{ $tokens[$key] }}</span>
                                        <input id="token_{{ $key }}" name="tokens[{{ $key }}]" type="color"
                                               value="{{ old('tokens.'.$key, $tokens[$key]) }}"
                                               class="h-8 w-10 cursor-pointer rounded-lg border border-slate-200"
                                               data-token="{{ $key }}" data-css="{{ $meta['css'] }}">
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </section>

                    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h2 class="text-sm font-semibold text-slate-900">Logo</h2>
                        <div class="mt-4 flex items-center gap-4">
                            <div class="grid h-16 w-16 flex-none place-items-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                                @if ($logo)
                                    <img src="{{ $logo }}" alt="Current logo" class="h-full w-full object-contain">
                                @else
                                    <span class="text-[10px] text-slate-400">No logo</span>
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <input id="logo" name="logo" type="file" accept="image/*" class="{{ $fileInput }}">
                                <p class="mt-1 text-xs text-slate-400">Square image, up to 2 MB.</p>
                                @error('logo')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </section>
                </div>


            </div>
            </div>

            {{-- ===== Draft preview: the ACTUAL mini program, rendered at a real phone size
                 (pick a device) and scaled down to fit, themed with the current DRAFT
                 (including unsaved edits). Customers only see the published version. ===== --}}
            <div style="position: sticky; top: 5rem; width: 20rem;">
                <div class="pv-head">
                    <span class="pv-badge"><span class="pv-dot"></span>Draft preview</span>
                    <label class="pv-device">
                        <span class="sr-only">Device</span>
                        <select id="pv-device" aria-label="Preview device">
                            <option value="390x844" selected>iPhone 14 · 390×844</option>
                            <option value="375x667">iPhone SE · 375×667</option>
                            <option value="430x932">iPhone Pro Max · 430×932</option>
                            <option value="412x915">Android · 412×915</option>
                            <option value="360x780">Small Android · 360×780</option>
                            <option value="320x568">Compact · 320×568</option>
                            <option value="448x900">Desktop browser · 448 wide</option>
                        </select>
                    </label>
                </div>
                <div class="pv-phone" id="pv-phone">
                    <div class="pv-screen" id="pv-screen">
                        <iframe id="mini-preview-frame" title="Mini program draft preview" loading="lazy"></iframe>
                    </div>
                </div>
                <p class="pv-note" id="pv-note">Shows your unsaved changes. Customers see the published version until you click Publish.</p>
            </div>
        </div>
    </form>

    <style>
        /* Draft preview: real device viewport scaled to fit the column (self-contained CSS). */
        .pv-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .75rem; }
        .pv-badge { display: inline-flex; align-items: center; gap: .375rem; border-radius: 999px; padding: .25rem .625rem;
                    background: #FFFBEB; color: #B45309; font-size: .75rem; font-weight: 600; }
        .pv-dot { width: .375rem; height: .375rem; border-radius: 999px; background: #F59E0B; }
        .pv-device select { border: 1px solid #E2E8F0; border-radius: .5rem; background: #fff; padding: .25rem 1.5rem .25rem .5rem;
                            font-size: .75rem; color: #334155; max-width: 11rem; }
        .pv-phone { margin: 0 auto; background: #0F172A; padding: 10px; border-radius: 2.2rem;
                    box-shadow: 0 20px 40px -20px rgba(15,23,42,.5); }
        .pv-screen { position: relative; overflow: hidden; border-radius: 1.6rem; background: #fff; }
        .pv-screen iframe { position: absolute; top: 0; left: 0; border: 0; background: #fff; transform-origin: 0 0; }
        .pv-note { margin: .75rem 0 0; text-align: center; font-size: .75rem; line-height: 1.4; color: #94A3B8; }
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

        /* On/off switch (self-contained so it doesn't depend on the CSS build). */
        .mini-switch { display: inline-flex; align-items: center; gap: .5rem; cursor: pointer; user-select: none; }
        .mini-switch input[type="checkbox"] { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .mini-switch-track { position: relative; width: 2.75rem; height: 1.5rem; border-radius: 999px;
                             background: #CBD5E1; transition: background .15s; }
        .mini-switch-thumb { position: absolute; top: .1875rem; left: .1875rem; width: 1.125rem; height: 1.125rem;
                             border-radius: 999px; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.25); transition: transform .15s; }
        .mini-switch input:checked + .mini-switch-track { background: #4F46E5; }
        .mini-switch input:checked + .mini-switch-track .mini-switch-thumb { transform: translateX(1.25rem); }
        .mini-switch input:focus-visible + .mini-switch-track { outline: 2px solid #6366F1; outline-offset: 2px; }
        .mini-switch-text { min-width: 1.75rem; font-size: .75rem; font-weight: 600; color: #475569; }
    </style>

    <script>
        (function () {
            const form = document.getElementById('mini-form');
            const previewFrame = document.getElementById('mini-preview-frame');
            const previewBase = @json($previewBase);
            const screens = @json($previewScreens);
            const tabKeys = Object.keys(screens);
            const activeInput = document.getElementById('active-tab');
            let currentTab = activeInput.value;
            let previewTimer;

            // ---------- Tabs ----------
            function showTab(key) {
                if (!tabKeys.includes(key)) key = tabKeys[0];
                currentTab = key;
                activeInput.value = key;
                document.querySelectorAll('[data-tab-panel]').forEach((p) => {
                    p.hidden = p.dataset.tabPanel !== key;
                });
                document.querySelectorAll('[data-tab-link]').forEach((a) => {
                    const on = a.dataset.tabLink === key;
                    a.classList.toggle('bg-genie-50', on);
                    a.classList.toggle('text-genie-700', on);
                    a.classList.toggle('text-slate-600', !on);
                    a.classList.toggle('hover:bg-slate-50', !on);
                    a.setAttribute('aria-current', on ? 'page' : 'false');
                });
                refreshPreview();
            }
            document.querySelectorAll('[data-tab-link]').forEach((a) => {
                a.addEventListener('click', (e) => {
                    e.preventDefault();
                    history.replaceState(null, '', `#${a.dataset.tabLink}`);
                    showTab(a.dataset.tabLink);
                });
            });
            window.addEventListener('hashchange', () => showTab(location.hash.slice(1)));
            // ---------- Device frame: render at the real viewport size, scale to fit ----------
            const deviceSel = document.getElementById('pv-device');
            const phone = document.getElementById('pv-phone');
            const screenBox = document.getElementById('pv-screen');
            const DEVICE_KEY = 'genie.miniPreviewDevice';
            try { const d = localStorage.getItem(DEVICE_KEY); if (d && deviceSel.querySelector(`option[value="${d}"]`)) deviceSel.value = d; } catch (e) {}
            function sizeDevice() {
                if (!previewFrame || !deviceSel) return;
                const [w, h] = deviceSel.value.split('x').map(Number);
                const maxW = 300;                                         // column (20rem) minus the frame
                const maxH = Math.max(320, window.innerHeight - 220);    // keep the whole phone on screen
                const scale = Math.min(maxW / w, maxH / h, 1);
                previewFrame.style.width = `${w}px`;
                previewFrame.style.height = `${h}px`;
                previewFrame.style.transform = `scale(${scale})`;
                screenBox.style.width = `${Math.round(w * scale)}px`;
                screenBox.style.height = `${Math.round(h * scale)}px`;
                phone.style.width = `${Math.round(w * scale) + 20}px`;
            }
            if (deviceSel) {
                deviceSel.addEventListener('change', () => {
                    try { localStorage.setItem(DEVICE_KEY, deviceSel.value); } catch (e) {}
                    sizeDevice();
                });
            }
            window.addEventListener('resize', sizeDevice);
            sizeDevice();

            // ---------- Live preview ----------
            function refreshPreview() {
                if (!previewFrame) return;
                const qs = new URLSearchParams();
                document.querySelectorAll('input[data-token]').forEach((i) => qs.append(`tokens[${i.dataset.token}]`, i.value));
                document.querySelectorAll('input[data-nav-label]').forEach((i) => qs.append(`nav[${i.dataset.navLabel}]`, i.value));
                const stToggle = document.getElementById('show-service-types');
                if (stToggle) qs.append('show_service_types', stToggle.checked ? '1' : '0');
                qs.append('screen', screens[currentTab] || 'menu');
                const src = `${previewBase}?${qs.toString()}`;
                if (previewFrame.src !== src) previewFrame.src = src;
            }
            const schedulePreview = () => { clearTimeout(previewTimer); previewTimer = setTimeout(refreshPreview, 300); };

            document.querySelectorAll('input[data-token]').forEach((input) => {
                input.addEventListener('input', () => {
                    const label = document.querySelector(`[data-token-label="${input.dataset.token}"]`);
                    if (label) label.textContent = input.value.toUpperCase();
                    schedulePreview();
                });
            });

            // Service type section switch: label, dim the icons card, refresh preview.
            const stToggle = document.getElementById('show-service-types');
            if (stToggle) {
                stToggle.addEventListener('change', () => {
                    const on = stToggle.checked;
                    const text = stToggle.closest('label').querySelector('[data-switch-text]');
                    if (text) text.textContent = on ? 'On' : 'Off';
                    const card = document.querySelector('[data-service-type-icons]');
                    if (card) card.style.opacity = on ? '' : '.55';
                    const note = document.querySelector('[data-st-hidden-note]');
                    if (note) note.hidden = on;
                    refreshPreview();
                });
            }

            // Nav label character counters.
            document.querySelectorAll('input[data-nav-label]').forEach((input) => {
                const counter = document.querySelector(`[data-nav-count="${input.dataset.navLabel}"]`);
                const update = () => { if (counter) counter.textContent = `${input.value.length}/${input.maxLength}`; };
                update();
                input.addEventListener('input', () => { update(); schedulePreview(); });
            });

            // ---------- Icon uploads: thumbnail preview (+ resize for nav icons) ----------
            function setThumb(key, src) {
                const thumb = document.querySelector(`[data-icon-thumb="${key}"]`);
                if (thumb) thumb.innerHTML = `<img src="${src}" alt="" class="h-6 w-6 object-contain">`;
            }
            document.querySelectorAll('input[data-preview-thumb]').forEach((input) => {
                input.addEventListener('change', () => {
                    const file = input.files && input.files[0];
                    if (!file || !file.type.startsWith('image/')) return;
                    const url = URL.createObjectURL(file);
                    const size = parseInt(input.dataset.resizeIcon || '0', 10);
                    if (!size) { setThumb(input.dataset.previewThumb, url); return; }

                    // Resize to SIZE x SIZE transparent PNG (fit, centred) before upload.
                    // The server resizes again as a safety net.
                    const img = new Image();
                    img.onload = () => {
                        const canvas = document.createElement('canvas');
                        canvas.width = size;
                        canvas.height = size;
                        const ctx = canvas.getContext('2d');
                        const scale = Math.min(size / img.naturalWidth, size / img.naturalHeight);
                        const w = Math.round(img.naturalWidth * scale);
                        const h = Math.round(img.naturalHeight * scale);
                        ctx.imageSmoothingQuality = 'high';
                        ctx.drawImage(img, Math.floor((size - w) / 2), Math.floor((size - h) / 2), w, h);
                        URL.revokeObjectURL(url);
                        canvas.toBlob((blob) => {
                            if (!blob) return;
                            try {
                                const resized = new File([blob], file.name.replace(/\.[^.]+$/, '') + '.png', { type: 'image/png' });
                                const dt = new DataTransfer();
                                dt.items.add(resized);
                                input.files = dt.files;
                            } catch (e) { /* unsupported: original is uploaded and resized server-side */ }
                            setThumb(input.dataset.previewThumb, canvas.toDataURL('image/png'));
                        }, 'image/png');
                    };
                    img.onerror = () => URL.revokeObjectURL(url);
                    img.src = url;
                });
            });

            // ---------- Unsaved-changes indicator + leave warning ----------
            let dirty = false;
            const pill = document.getElementById('unsaved-pill');
            const markDirty = () => {
                if (dirty) return;
                dirty = true;
                pill.classList.remove('hidden');
                pill.classList.add('inline-flex');
            };
            form.addEventListener('input', markDirty);
            form.addEventListener('change', markDirty);
            form.addEventListener('submit', () => { dirty = false; });
            window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

            // ---------- Copy live link ----------
            const copyBtn = document.getElementById('copy-live-url');
            if (copyBtn) {
                copyBtn.addEventListener('click', async () => {
                    const label = copyBtn.querySelector('[data-copy-label]');
                    try {
                        await navigator.clipboard.writeText(copyBtn.dataset.url);
                        label.textContent = 'Copied!';
                        setTimeout(() => { label.textContent = 'Copy'; }, 1500);
                    } catch (e) {
                        const range = document.createRange();
                        range.selectNodeContents(document.getElementById('live-url'));
                        const sel = window.getSelection();
                        sel.removeAllRanges();
                        sel.addRange(range);
                    }
                });
            }

            // Initial tab: a tab with errors (server-chosen) wins; else the URL hash.
            const hasErrors = @json($errors->any());
            const fromHash = location.hash.slice(1);
            showTab(!hasErrors && tabKeys.includes(fromHash) ? fromHash : currentTab);
        })();
    </script>
@endsection
