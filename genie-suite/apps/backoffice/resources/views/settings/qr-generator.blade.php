@extends('layouts.app')

@section('title', 'QR Generator — Genie Portal')
@section('heading', 'QR Generator')

@section('content')
    {{--
        Settings → QR Generator. Everything below runs in the browser:
          - QR codes: vendor/qrcode-generator (error correction H, so a centre logo is safe)
          - PDF:      vendor/jspdf (A4; QR codes laid out in a grid by size)
        Styling is self-contained (`.qg-*`) so it doesn't depend on the CSS build.
    --}}
    <style>
        .qg { --qg-brand: #4F46E5; --qg-brand-soft: #EEF2FF; --qg-ink: #0F172A; --qg-muted: #64748B;
              --qg-line: #E2E8F0; --qg-bg: #F8FAFC; color: var(--qg-ink); }
        .qg *, .qg *::before, .qg *::after { box-sizing: border-box; }
        .qg-shell { display: grid; grid-template-columns: minmax(0, 1fr) 26rem; gap: 1.5rem; align-items: start; }
        @media (max-width: 1100px) { .qg-shell { grid-template-columns: minmax(0, 1fr); } }
        .qg-card { background: #fff; border: 1px solid var(--qg-line); border-radius: 1rem; box-shadow: 0 1px 2px rgba(15,23,42,.04); }
        .qg-section { padding: 1.25rem 1.5rem; }
        .qg-section + .qg-section { border-top: 1px solid var(--qg-line); }
        .qg-step { display: flex; align-items: center; gap: .625rem; margin-bottom: .875rem; }
        .qg-step-num { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem;
                       border-radius: 999px; background: var(--qg-brand-soft); color: var(--qg-brand); font-size: .75rem; font-weight: 700; }
        .qg-step h2 { margin: 0; font-size: .9375rem; font-weight: 700; }
        .qg-step p { margin: 0 0 0 auto; font-size: .75rem; color: var(--qg-muted); }
        .qg-select, .qg-input, .qg-textarea { width: 100%; border: 1px solid var(--qg-line); border-radius: .75rem; background: #fff;
                       padding: .625rem .875rem; font: inherit; font-size: .875rem; color: var(--qg-ink); outline: none; }
        .qg-select:focus, .qg-input:focus, .qg-textarea:focus { border-color: var(--qg-brand); box-shadow: 0 0 0 3px rgba(79,70,229,.15); }
        .qg-textarea { min-height: 4.5rem; resize: vertical; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .qg-facts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; margin-top: .875rem;
                    background: var(--qg-bg); border-radius: .75rem; padding: .875rem 1rem; }
        .qg-fact span { display: block; font-size: .6875rem; text-transform: uppercase; letter-spacing: .04em; color: var(--qg-muted); }
        .qg-fact strong { display: block; margin-top: .125rem; font-size: .875rem; font-weight: 600; overflow-wrap: anywhere; }
        .qg-types { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
        .qg-type { position: relative; display: flex; gap: .75rem; padding: 1rem; border: 1.5px solid var(--qg-line); border-radius: .875rem;
                   cursor: pointer; transition: border-color .15s, background .15s; }
        .qg-type input { position: absolute; opacity: 0; pointer-events: none; }
        .qg-type:has(input:checked) { border-color: var(--qg-brand); background: var(--qg-brand-soft); }
        .qg-type:has(input:disabled) { opacity: .45; cursor: not-allowed; }
        .qg-type-icon { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 2.5rem; height: 2.5rem;
                        border-radius: .75rem; background: #fff; color: var(--qg-brand); border: 1px solid var(--qg-line); }
        .qg-type-icon svg { width: 1.25rem; height: 1.25rem; }
        .qg-sts { display: flex; flex-wrap: wrap; gap: .5rem; }
        .qg-st { position: relative; display: inline-flex; align-items: center; padding: .5rem .875rem; border: 1.5px solid var(--qg-line);
                 border-radius: 999px; font-size: .8125rem; font-weight: 600; cursor: pointer; user-select: none; }
        .qg-st input { position: absolute; opacity: 0; pointer-events: none; }
        .qg-st:has(input:checked) { border-color: var(--qg-brand); background: var(--qg-brand-soft); }
        .qg-st:has(input:focus-visible) { outline: 2px solid var(--qg-brand); outline-offset: 2px; }
        .qg-type strong { display: block; font-size: .875rem; }
        .qg-type small { display: block; margin-top: .125rem; font-size: .75rem; color: var(--qg-muted); line-height: 1.4; }
        .qg-chips { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .625rem; max-height: 6.5rem; overflow: auto; }
        .qg-chip { border-radius: 999px; background: var(--qg-bg); border: 1px solid var(--qg-line); padding: .125rem .5rem; font-size: .75rem; }
        .qg-hint { margin: .5rem 0 0; font-size: .75rem; color: var(--qg-muted); }
        .qg-error { margin: .5rem 0 0; font-size: .75rem; color: #DC2626; }
        .qg-slider { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: .625rem; align-items: center; }
        .qg-slider + .qg-slider-scale { display: flex; justify-content: space-between; margin: .25rem 2.375rem 0; font-size: .6875rem; color: var(--qg-muted); }
        .qg-slider-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: .5rem; }
        .qg-slider-head label { font-size: .8125rem; font-weight: 600; }
        .qg-badge { border-radius: 999px; background: var(--qg-brand-soft); color: var(--qg-brand); padding: .125rem .625rem;
                    font-size: .75rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .qg-step-btn { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem;
                       border: 1px solid var(--qg-line); border-radius: .5rem; background: #fff; color: var(--qg-ink); cursor: pointer; font-size: 1rem; line-height: 1; }
        .qg-step-btn:hover { border-color: var(--qg-brand); color: var(--qg-brand); }
        .qg input[type="range"] { width: 100%; accent-color: var(--qg-brand); }
        .qg-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
        @media (max-width: 700px) { .qg-two, .qg-types, .qg-facts { grid-template-columns: minmax(0, 1fr); } }
        .qg-drop { display: flex; align-items: center; gap: .875rem; padding: .875rem; border: 1.5px dashed var(--qg-line);
                   border-radius: .875rem; background: var(--qg-bg); }
        .qg-drop-thumb { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 3.25rem; height: 3.25rem;
                         border-radius: .75rem; background: #fff; border: 1px solid var(--qg-line); overflow: hidden; color: var(--qg-muted); }
        .qg-drop-thumb img { width: 100%; height: 100%; object-fit: contain; }
        .qg-btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; border-radius: .75rem;
                  padding: .625rem 1rem; font: inherit; font-size: .875rem; font-weight: 600; cursor: pointer; border: 1px solid transparent; }
        .qg-btn svg { width: 1rem; height: 1rem; }
        .qg-btn-primary { background: var(--qg-brand); color: #fff; }
        .qg-btn-primary:hover { background: #4338CA; }
        .qg-btn-primary:disabled { opacity: .5; cursor: not-allowed; }
        .qg-btn-ghost { background: #fff; border-color: var(--qg-line); color: var(--qg-ink); }
        .qg-btn-ghost:hover { background: var(--qg-bg); }
        .qg-btn-link { background: none; border: 0; padding: 0; color: var(--qg-brand); font-weight: 600; cursor: pointer; font-size: .8125rem; }
        .qg-btn-danger { background: none; border: 0; padding: 0; color: #DC2626; font-weight: 600; cursor: pointer; font-size: .8125rem; }
        .qg-check { display: inline-flex; align-items: center; gap: .5rem; font-size: .8125rem; color: var(--qg-ink); cursor: pointer; }
        .qg-check input { accent-color: var(--qg-brand); width: 1rem; height: 1rem; }

        /* Preview */
        .qg-preview { position: sticky; top: 1.5rem; }
        .qg-stage { display: flex; flex-direction: column; align-items: center; padding: 1.5rem;
                    background: radial-gradient(circle at 1px 1px, #E2E8F0 1px, transparent 0) 0 0 / 16px 16px, var(--qg-bg);
                    border-radius: .875rem; }
        .qg-sticker { width: 16rem; background: #fff; border-radius: 1rem; padding: 1rem 1rem .875rem;
                      box-shadow: 0 10px 30px -12px rgba(15,23,42,.35); text-align: center; }
        .qg-sticker canvas { display: block; width: 100%; height: auto; image-rendering: pixelated; }
        .qg-sticker-title { margin: .625rem 0 0; font-size: .9375rem; font-weight: 800; }
        .qg-sticker-sub { margin: .125rem 0 0; font-size: .75rem; color: var(--qg-muted); }
        .qg-nav { display: flex; align-items: center; justify-content: center; gap: .75rem; margin-top: .875rem; font-size: .75rem; color: var(--qg-muted); }
        .qg-url { display: flex; align-items: center; gap: .5rem; margin-top: 1rem; padding: .5rem .5rem .5rem .75rem; border: 1px solid var(--qg-line); border-radius: .75rem; background: #fff; }
        .qg-url code { flex: 1; min-width: 0; font-size: .75rem; color: var(--qg-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .qg-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; margin-top: 1rem; }
        .qg-stat { background: var(--qg-bg); border-radius: .75rem; padding: .625rem; text-align: center; }
        .qg-stat strong { display: block; font-size: 1.125rem; font-variant-numeric: tabular-nums; }
        .qg-stat span { font-size: .6875rem; color: var(--qg-muted); }
        .qg-actions { display: grid; gap: .5rem; margin-top: 1rem; }
        .qg-empty { padding: 2rem; text-align: center; color: var(--qg-muted); font-size: .875rem; }
    </style>

    <div class="qg">
        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem;">
            <div>
                <p style="margin: 0; font-size: .875rem; color: var(--qg-muted);">
                    Create printable QR codes that open your mini program. Table QR codes go straight to the dine-in menu
                    for that table; general QR codes open pick up, takeaway and delivery.
                </p>
            </div>
            <button type="button" class="qg-btn qg-btn-ghost" id="qg-clear">Clear all</button>
        </div>

        @if (count($stores) === 0)
            <div class="qg-card qg-empty">
                You don't have any stores yet. <a href="{{ route('portal.stores.create') }}" style="color: var(--qg-brand); font-weight: 600;">Create a store</a> first.
            </div>
        @else
        <div class="qg-shell">
            {{-- ================= Configuration ================= --}}
            <div class="qg-card">
                {{-- 1. Store --}}
                <div class="qg-section">
                    <div class="qg-step"><span class="qg-step-num">1</span><h2>Store</h2></div>
                    <select id="qg-store" class="qg-select">
                        @foreach ($stores as $s)
                            <option value="{{ $s['store_id'] }}">{{ $s['name'] }} ({{ $s['store_id'] }}){{ $s['active'] ? '' : ' — inactive' }}</option>
                        @endforeach
                    </select>
                    <div class="qg-facts">
                        <div class="qg-fact"><span>Store ID</span><strong id="qg-f-id">—</strong></div>
                        <div class="qg-fact"><span>Store name</span><strong id="qg-f-name">—</strong></div>
                        <div class="qg-fact"><span>Service types</span><strong id="qg-f-types">—</strong></div>
                    </div>
                    <p class="qg-error" id="qg-store-warn" hidden></p>
                </div>

                {{-- 2. QR type --}}
                <div class="qg-section">
                    <div class="qg-step"><span class="qg-step-num">2</span><h2>QR type</h2></div>
                    <div class="qg-types">
                        <label class="qg-type">
                            <input type="radio" name="qg-mode" value="t" checked>
                            <span class="qg-type-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9h18M5 9v11M19 9v11M8 9V5h8v4"/></svg></span>
                            <span><strong>Table QR</strong><small>One code per table. Opens the dine-in menu with the table number set.</small></span>
                        </label>
                        <label class="qg-type">
                            <input type="radio" name="qg-mode" value="g">
                            <span class="qg-type-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h9l3 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1zM6 7h12"/></svg></span>
                            <span><strong>General QR</strong><small>For counters, posters and flyers. Opens pick up, takeaway and delivery.</small></span>
                        </label>
                    </div>
                </div>

                {{-- 3. Service type --}}
                <div class="qg-section">
                    <div class="qg-step"><span class="qg-step-num">3</span><h2>Service type</h2></div>
                    <div class="qg-sts" id="qg-sts" role="radiogroup" aria-label="Service type"></div>
                    <p class="qg-hint" id="qg-st-hint"></p>
                </div>

                {{-- 4. Tables (Table QR only) --}}
                <div class="qg-section" id="qg-tables-section">
                    <div class="qg-step"><span class="qg-step-num">4</span><h2>Tables</h2><p id="qg-table-count">0 tables</p></div>
                    <textarea id="qg-tables" class="qg-textarea" placeholder="1-20, A1-A5, VIP" spellcheck="false">1-10</textarea>
                    <p class="qg-hint">Separate with commas or new lines. Ranges like <code>1-20</code> or <code>A1-A10</code> are expanded. Up to 300 tables, 10 characters each (letters, numbers, dash).</p>
                    <p class="qg-error" id="qg-tables-error" hidden></p>
                    <div class="qg-chips" id="qg-table-chips"></div>
                </div>

                {{-- 4. Size & logo --}}
                <div class="qg-section">
                    <div class="qg-step"><span class="qg-step-num" id="qg-step-size">5</span><h2>Size &amp; logo</h2></div>
                    <div class="qg-two">
                        <div>
                            <div class="qg-slider-head"><label for="qg-size">QR code size</label><span class="qg-badge" id="qg-size-out">50 mm</span></div>
                            <div class="qg-slider">
                                <button type="button" class="qg-step-btn" data-step="qg-size" data-delta="-5" aria-label="Smaller">−</button>
                                <input type="range" id="qg-size" min="15" max="300" step="1" value="50">
                                <button type="button" class="qg-step-btn" data-step="qg-size" data-delta="5" aria-label="Bigger">+</button>
                            </div>
                            <div class="qg-slider-scale"><span>15 mm</span><span>150 mm</span><span>300 mm</span></div>
                            <p class="qg-hint">Smaller size = more QR codes per row in the PDF. 30 mm+ recommended for tables.</p>
                        </div>
                        <div>
                            <div class="qg-slider-head"><label for="qg-logo-size">Logo size</label><span class="qg-badge" id="qg-logo-out">20%</span></div>
                            <div class="qg-slider">
                                <button type="button" class="qg-step-btn" data-step="qg-logo-size" data-delta="-1" aria-label="Smaller">−</button>
                                <input type="range" id="qg-logo-size" min="5" max="40" step="1" value="20">
                                <button type="button" class="qg-step-btn" data-step="qg-logo-size" data-delta="1" aria-label="Bigger">+</button>
                            </div>
                            <div class="qg-slider-scale"><span>5%</span><span>20%</span><span>40%</span></div>
                            <p class="qg-hint">Relative to the QR code width. Keep at 30% or less for reliable scanning.</p>
                            <p class="qg-error" id="qg-logo-warn" hidden>Above 30% some phones may not scan the code. Test it before printing.</p>
                        </div>
                    </div>

                    <div style="margin-top: 1.25rem;">
                        <div class="qg-slider-head"><label>Centre logo (optional)</label></div>
                        <div class="qg-drop">
                            <span class="qg-drop-thumb" id="qg-logo-thumb">
                                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/></svg>
                            </span>
                            <div style="flex: 1; min-width: 0;">
                                <label class="qg-btn-link" style="cursor: pointer;">
                                    <span id="qg-logo-label">Upload image</span>
                                    <input type="file" id="qg-logo" accept="image/png,image/jpeg,image/webp" hidden>
                                </label>
                                <p class="qg-hint" style="margin-top: .125rem;">Square PNG with a transparent background works best. Max 5 MB. Stays on this device.</p>
                                <p class="qg-error" id="qg-logo-error" hidden></p>
                            </div>
                            <button type="button" class="qg-btn-danger" id="qg-logo-remove" hidden>Remove</button>
                        </div>
                    </div>

                    <div style="margin-top: 1rem;">
                        <label class="qg-check"><input type="checkbox" id="qg-labels" checked> Print store name and table under each QR code</label>
                    </div>
                </div>
            </div>

            {{-- ================= Preview ================= --}}
            <div class="qg-card qg-section qg-preview">
                <div class="qg-step" style="margin-bottom: .75rem;"><h2>Preview</h2><p id="qg-preview-of"></p></div>
                <div class="qg-stage">
                    <div class="qg-sticker">
                        <canvas id="qg-canvas" width="600" height="600" aria-label="QR code preview"></canvas>
                        <p class="qg-sticker-title" id="qg-p-title"></p>
                        <p class="qg-sticker-sub" id="qg-p-sub"></p>
                    </div>
                    <div class="qg-nav" id="qg-nav">
                        <button type="button" class="qg-step-btn" id="qg-prev" aria-label="Previous">‹</button>
                        <span id="qg-nav-text">1 / 1</span>
                        <button type="button" class="qg-step-btn" id="qg-next" aria-label="Next">›</button>
                    </div>
                </div>

                <div class="qg-url">
                    <code id="qg-url" title=""></code>
                    <button type="button" class="qg-btn-link" id="qg-copy">Copy</button>
                    <a href="#" target="_blank" rel="noopener" class="qg-btn-link" id="qg-open" style="text-decoration: none;">Test ↗</a>
                </div>

                <div class="qg-stats">
                    <div class="qg-stat"><strong id="qg-s-count">0</strong><span>QR codes</span></div>
                    <div class="qg-stat"><strong id="qg-s-row">0</strong><span>per row</span></div>
                    <div class="qg-stat"><strong id="qg-s-pages">0</strong><span>A4 pages</span></div>
                </div>

                <div class="qg-actions">
                    <button type="button" class="qg-btn qg-btn-primary" id="qg-generate">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                        <span id="qg-generate-text">Generate PDF</span>
                    </button>
                    <button type="button" class="qg-btn qg-btn-ghost" id="qg-png">Download this QR as PNG</button>
                </div>
                <p class="qg-error" id="qg-gen-error" hidden></p>
            </div>
        </div>
        @endif
    </div>

    @if (count($stores))
    <script src="{{ asset('vendor/qrcode-generator-1.4.4/qrcode.js') }}"></script>
    <script src="{{ asset('vendor/jspdf-2.5.1/jspdf.umd.min.js') }}"></script>
    <script>
    (function () {
        const STORES = @json($stores);
        const QR_BASE = @json($qrBase);
        const MAX_TABLES = 300;
        const TABLE_RE = /^[A-Za-z0-9-]{1,10}$/;
        const $ = (id) => document.getElementById(id);

        const state = { index: 0, logo: null, logoName: '' };

        // ---------- Inputs ----------
        const storeSel = $('qg-store'), sizeIn = $('qg-size'), logoSizeIn = $('qg-logo-size');
        const tablesIn = $('qg-tables'), labelsIn = $('qg-labels');
        const mode = () => document.querySelector('input[name="qg-mode"]:checked').value;
        const store = () => STORES.find((s) => s.store_id === storeSel.value) || STORES[0];

        // Expand "1-20, A1-A5, VIP" into a unique list. Returns {list, error}.
        function parseTables(text) {
            const out = [];
            const seen = new Set();
            for (const raw of text.split(/[\n,]+/)) {
                const token = raw.trim();
                if (!token) continue;
                const m = token.match(/^([A-Za-z]*)(\d+)\s*-\s*\1?(\d+)$/);
                let items = [token];
                if (m) {
                    const [, prefix, a, b] = m;
                    const from = parseInt(a, 10), to = parseInt(b, 10);
                    if (to < from) return { list: out, error: `“${token}”: the range goes backwards.` };
                    if (to - from >= MAX_TABLES) return { list: out, error: `“${token}” is more than ${MAX_TABLES} tables.` };
                    items = [];
                    for (let n = from; n <= to; n++) items.push(prefix + (a.length > 1 && a.startsWith('0') ? String(n).padStart(a.length, '0') : n));
                }
                for (const t of items) {
                    if (!TABLE_RE.test(t)) return { list: out, error: `“${t}” isn't a valid table name (letters, numbers, dash; max 10).` };
                    const key = t.toUpperCase();
                    if (seen.has(key)) continue;
                    seen.add(key);
                    out.push(t);
                    if (out.length > MAX_TABLES) return { list: out.slice(0, MAX_TABLES), error: `Only ${MAX_TABLES} tables per PDF.` };
                }
            }
            return { list: out, error: null };
        }

        function buildUrl(storeId, m, table, st) {
            const qs = new URLSearchParams({ s: storeId, m });
            if (m === 't') qs.set('t', table);
            if (st) qs.set('st', st);
            return `${QR_BASE}?${qs.toString()}`;
        }

        // ---------- Service type ----------
        // Types that fit the QR kind: table → dine in / eat in; general → the rest.
        const typesFor = (s, m) => (s.service_types || []).filter((t) => t.dine_in === (m === 't'));
        let chosenSt = ''; // '' = customer chooses
        function renderServiceTypes() {
            const s = store(), m = mode();
            const list = typesFor(s, m);
            if (chosenSt && !list.some((t) => t.value === chosenSt)) chosenSt = '';
            const opts = [{ value: '', label: list.length > 1 ? 'Customer chooses' : (list[0]?.label || 'Any') }]
                .concat(list.length > 1 ? list : []);
            const box = $('qg-sts');
            box.replaceChildren(...opts.map((o) => {
                const l = document.createElement('label');
                l.className = 'qg-st';
                const r = document.createElement('input');
                r.type = 'radio'; r.name = 'qg-st'; r.value = o.value; r.checked = o.value === chosenSt;
                r.addEventListener('change', () => { chosenSt = r.value; state.index = 0; render(); });
                l.append(r, document.createTextNode(o.label));
                return l;
            }));
            const picked = list.find((t) => t.value === chosenSt);
            $('qg-st-hint').textContent = !list.length
                ? 'This store has no matching service type enabled.'
                : picked
                    ? `Customers who scan get the ${picked.label} menu only.`
                    : (list.length > 1
                        ? `Customers choose between ${list.map((t) => t.label).join(', ')}.`
                        : `Only ${list[0].label} is enabled for this kind of QR at this store.`);
        }
        const stLabel = (m) => {
            const s = store();
            const picked = (s.service_types || []).find((t) => t.value === chosenSt);
            if (picked) return picked.label;
            const list = typesFor(s, m).map((t) => t.label);
            return list.length ? list.join(' / ') : (m === 't' ? 'Dine in' : 'Pick up / Takeaway / Delivery');
        };

        // Every QR code that will go into the PDF: [{url, title, sub}]
        function items() {
            const s = store();
            if (mode() === 'g') {
                return [{ url: buildUrl(s.store_id, 'g', null, chosenSt), title: s.name, sub: `Scan to order · ${stLabel('g')}` }];
            }
            const { list } = parseTables(tablesIn.value);
            const stSub = chosenSt ? ` · ${stLabel('t')}` : '';
            return list.map((t) => ({ url: buildUrl(s.store_id, 't', t, chosenSt), title: `Table ${t}`, sub: `${s.name} · Scan to order${stSub}` }));
        }

        // ---------- QR rendering ----------
        // Draws a QR (error correction H) on a square canvas of `px` pixels, with a
        // 4-module quiet zone and the optional centre logo on a white rounded plate.
        function drawQr(canvas, url, px) {
            const qr = qrcode(0, 'H');
            qr.addData(url, 'Byte');
            qr.make();
            const n = qr.getModuleCount();
            const quiet = 4;
            const cell = px / (n + quiet * 2);
            canvas.width = canvas.height = px;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, px, px);
            ctx.fillStyle = '#000';
            for (let r = 0; r < n; r++) {
                for (let c = 0; c < n; c++) {
                    if (qr.isDark(r, c)) {
                        ctx.fillRect(Math.floor((c + quiet) * cell), Math.floor((r + quiet) * cell),
                                     Math.ceil(cell), Math.ceil(cell));
                    }
                }
            }
            if (state.logo) {
                const qrPx = n * cell;
                const size = qrPx * (parseInt(logoSizeIn.value, 10) / 100);
                const pad = size * 0.12;
                const x = (px - size) / 2, y = (px - size) / 2;
                ctx.fillStyle = '#fff';
                roundRect(ctx, x - pad, y - pad, size + pad * 2, size + pad * 2, (size + pad * 2) * 0.18);
                ctx.fill();
                const img = state.logo;
                const scale = Math.min(size / img.naturalWidth, size / img.naturalHeight);
                const w = img.naturalWidth * scale, h = img.naturalHeight * scale;
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(img, (px - w) / 2, (px - h) / 2, w, h);
            }
            return canvas;
        }
        function roundRect(ctx, x, y, w, h, r) {
            ctx.beginPath();
            ctx.moveTo(x + r, y);
            ctx.arcTo(x + w, y, x + w, y + h, r);
            ctx.arcTo(x + w, y + h, x, y + h, r);
            ctx.arcTo(x, y + h, x, y, r);
            ctx.arcTo(x, y, x + w, y, r);
            ctx.closePath();
        }

        // ---------- PDF layout (A4 portrait, mm) ----------
        const PAGE_W = 210, PAGE_H = 297, MARGIN = 10, GAP = 6;
        function layout(sizeMm, withLabels) {
            const labelH = withLabels ? Math.max(6, Math.min(16, sizeMm * 0.18)) : 0;
            const cellH = sizeMm + labelH;
            const fits = sizeMm <= PAGE_W - MARGIN * 2 && cellH <= PAGE_H - MARGIN * 2;
            if (!fits) {
                return { custom: true, perRow: 1, perPage: 1, labelH, pageW: sizeMm + MARGIN * 2, pageH: cellH + MARGIN * 2 };
            }
            const perRow = Math.max(1, Math.floor((PAGE_W - MARGIN * 2 + GAP) / (sizeMm + GAP)));
            const rows = Math.max(1, Math.floor((PAGE_H - MARGIN * 2 + GAP) / (cellH + GAP)));
            return { custom: false, perRow, perPage: perRow * rows, labelH, pageW: PAGE_W, pageH: PAGE_H };
        }

        // ---------- UI sync ----------
        function render() {
            const s = store();
            $('qg-f-id').textContent = s.store_id;
            $('qg-f-name').textContent = s.name;
            $('qg-f-types').textContent = s.types.length ? s.types.join(', ') : 'None enabled';

            const m = mode();
            const tableRadio = document.querySelector('input[name="qg-mode"][value="t"]');
            const generalRadio = document.querySelector('input[name="qg-mode"][value="g"]');
            // Warn (don't block) if the store doesn't offer the matching service type.
            const warn = $('qg-store-warn');
            const missing = m === 't' ? !s.has_dine_in : !s.has_general;
            warn.hidden = !missing;
            warn.textContent = m === 't'
                ? 'This store has no Dine in / Eat in service enabled. Customers will see the menu without dine-in ordering.'
                : 'This store only offers dine-in. Enable Pick up, Takeaway or Delivery in Stores for general QR codes.';
            if (!s.active) { warn.hidden = false; warn.textContent = 'This store is inactive. QR codes will open it, but customers may not be able to order.'; }

            renderServiceTypes();
            $('qg-tables-section').hidden = m !== 't';
            $('qg-step-size').textContent = m === 't' ? '5' : '4';

            const parsed = parseTables(tablesIn.value);
            $('qg-tables-error').hidden = !parsed.error;
            $('qg-tables-error').textContent = parsed.error || '';
            $('qg-table-count').textContent = `${parsed.list.length} ${parsed.list.length === 1 ? 'table' : 'tables'}`;
            const chips = $('qg-table-chips');
            chips.replaceChildren(...parsed.list.slice(0, 60).map((t) => {
                const el = document.createElement('span');
                el.className = 'qg-chip';
                el.textContent = t;
                return el;
            }));
            if (parsed.list.length > 60) {
                const more = document.createElement('span');
                more.className = 'qg-chip';
                more.textContent = `+${parsed.list.length - 60} more`;
                chips.append(more);
            }

            $('qg-size-out').textContent = `${sizeIn.value} mm`;
            $('qg-logo-out').textContent = `${logoSizeIn.value}%`;
            $('qg-logo-warn').hidden = !(state.logo && parseInt(logoSizeIn.value, 10) > 30);

            const list = items();
            state.index = Math.min(state.index, Math.max(0, list.length - 1));
            const cur = list[state.index];
            $('qg-nav').hidden = list.length <= 1;
            $('qg-nav-text').textContent = `${state.index + 1} / ${list.length}`;
            $('qg-preview-of').textContent = m === 't' ? 'Table QR' : 'General QR';

            const gen = $('qg-generate');
            gen.disabled = !cur || !!(m === 't' && parsed.error);
            $('qg-generate-text').textContent = cur ? `Generate ${list.length} QR ${list.length === 1 ? 'code' : 'codes'} (PDF)` : 'Add at least one table';
            $('qg-png').disabled = !cur;

            if (cur) {
                drawQr($('qg-canvas'), cur.url, 600);
                $('qg-p-title').textContent = cur.title;
                $('qg-p-sub').textContent = cur.sub;
                $('qg-url').textContent = cur.url;
                $('qg-url').title = cur.url;
                $('qg-open').href = cur.url;
            } else {
                const ctx = $('qg-canvas').getContext('2d');
                ctx.fillStyle = '#F1F5F9';
                ctx.fillRect(0, 0, 600, 600);
                $('qg-p-title').textContent = 'No tables yet';
                $('qg-p-sub').textContent = '';
                $('qg-url').textContent = '';
                $('qg-open').removeAttribute('href');
            }

            const lay = layout(parseInt(sizeIn.value, 10), labelsIn.checked);
            $('qg-s-count').textContent = list.length;
            $('qg-s-row').textContent = lay.perRow;
            $('qg-s-pages').textContent = list.length ? Math.ceil(list.length / lay.perPage) : 0;
            $('qg-s-pages').nextElementSibling.textContent = lay.custom ? 'pages (custom size)' : 'A4 pages';
        }

        // ---------- Events ----------
        [storeSel, sizeIn, logoSizeIn, labelsIn].forEach((el) => el.addEventListener('input', render));
        tablesIn.addEventListener('input', () => { state.index = 0; render(); });
        document.querySelectorAll('input[name="qg-mode"]').forEach((r) => r.addEventListener('change', () => { state.index = 0; render(); }));
        document.querySelectorAll('[data-step]').forEach((b) => b.addEventListener('click', () => {
            const input = $(b.dataset.step);
            input.value = Math.min(+input.max, Math.max(+input.min, +input.value + +b.dataset.delta));
            render();
        }));
        $('qg-prev').addEventListener('click', () => { const n = items().length; state.index = (state.index - 1 + n) % n; render(); });
        $('qg-next').addEventListener('click', () => { const n = items().length; state.index = (state.index + 1) % n; render(); });

        $('qg-logo').addEventListener('change', (e) => {
            const file = e.target.files && e.target.files[0];
            const err = $('qg-logo-error');
            err.hidden = true;
            if (!file) return;
            if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) { err.textContent = 'Use a PNG, JPG or WebP image.'; err.hidden = false; return; }
            if (file.size > 5 * 1024 * 1024) { err.textContent = 'The image must be 5 MB or smaller.'; err.hidden = false; return; }
            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => {
                state.logo = img;
                $('qg-logo-thumb').replaceChildren(img.cloneNode());
                $('qg-logo-label').textContent = 'Change image';
                $('qg-logo-remove').hidden = false;
                render();
            };
            img.onerror = () => { err.textContent = 'That image could not be read.'; err.hidden = false; URL.revokeObjectURL(url); };
            img.src = url;
        });
        function removeLogo() {
            state.logo = null;
            $('qg-logo').value = '';
            $('qg-logo-thumb').innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/></svg>';
            $('qg-logo-label').textContent = 'Upload image';
            $('qg-logo-remove').hidden = true;
        }
        $('qg-logo-remove').addEventListener('click', () => { removeLogo(); render(); });

        $('qg-clear').addEventListener('click', () => {
            storeSel.selectedIndex = 0;
            document.querySelector('input[name="qg-mode"][value="t"]').checked = true;
            chosenSt = '';
            tablesIn.value = '1-10';
            sizeIn.value = 50;
            logoSizeIn.value = 20;
            labelsIn.checked = true;
            state.index = 0;
            removeLogo();
            render();
        });

        $('qg-copy').addEventListener('click', async () => {
            const btn = $('qg-copy');
            try { await navigator.clipboard.writeText($('qg-url').textContent); btn.textContent = 'Copied!'; }
            catch (e) { btn.textContent = 'Copy failed'; }
            setTimeout(() => { btn.textContent = 'Copy'; }, 1500);
        });

        const slug = (v) => String(v).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'qr';

        $('qg-png').addEventListener('click', () => {
            const cur = items()[state.index];
            if (!cur) return;
            const canvas = drawQr(document.createElement('canvas'), cur.url, 1200);
            const a = document.createElement('a');
            a.href = canvas.toDataURL('image/png');
            a.download = `qr-${slug(store().store_id)}-${slug(cur.title)}.png`;
            a.click();
        });

        $('qg-generate').addEventListener('click', async () => {
            const list = items();
            const err = $('qg-gen-error');
            err.hidden = true;
            if (!list.length) return;
            if (!window.jspdf || !window.qrcode) { err.textContent = 'The QR/PDF library could not be loaded. Refresh the page and try again.'; err.hidden = false; return; }

            const btn = $('qg-generate');
            btn.disabled = true;
            $('qg-generate-text').textContent = 'Generating…';
            await new Promise((r) => setTimeout(r, 30)); // let the label repaint

            try {
                const sizeMm = parseInt(sizeIn.value, 10);
                const withLabels = labelsIn.checked;
                const lay = layout(sizeMm, withLabels);
                const { jsPDF } = window.jspdf;
                const pdf = new jsPDF({ unit: 'mm', format: lay.custom ? [lay.pageW, lay.pageH] : 'a4', orientation: 'portrait', compress: true });
                // ~300 dpi, capped so huge codes don't exhaust memory.
                const px = Math.min(2400, Math.max(300, Math.round(sizeMm / 25.4 * 300)));
                const canvas = document.createElement('canvas');

                // Centre the grid horizontally on A4.
                const gridW = lay.perRow * sizeMm + (lay.perRow - 1) * GAP;
                const left = lay.custom ? MARGIN : (PAGE_W - gridW) / 2;

                list.forEach((it, i) => {
                    const onPage = i % lay.perPage;
                    if (i > 0 && onPage === 0) pdf.addPage(lay.custom ? [lay.pageW, lay.pageH] : 'a4', 'portrait');
                    const col = onPage % lay.perRow;
                    const row = Math.floor(onPage / lay.perRow);
                    const x = left + col * (sizeMm + GAP);
                    const y = MARGIN + row * (sizeMm + lay.labelH + GAP);

                    drawQr(canvas, it.url, px);
                    pdf.addImage(canvas.toDataURL('image/png'), 'PNG', x, y, sizeMm, sizeMm, undefined, 'FAST');

                    if (withLabels) {
                        const titlePt = Math.max(6, Math.min(28, sizeMm * 0.22));
                        pdf.setFont('helvetica', 'bold');
                        pdf.setFontSize(titlePt);
                        pdf.text(it.title, x + sizeMm / 2, y + sizeMm + titlePt * 0.36, { align: 'center', maxWidth: sizeMm });
                        if (sizeMm >= 35) {
                            pdf.setFont('helvetica', 'normal');
                            pdf.setFontSize(Math.max(6, titlePt * 0.5));
                            pdf.setTextColor(100);
                            pdf.text(it.sub, x + sizeMm / 2, y + sizeMm + titlePt * 0.36 + titlePt * 0.3, { align: 'center', maxWidth: sizeMm });
                            pdf.setTextColor(0);
                        }
                    }
                });

                const kind = (mode() === 't' ? 'tables' : 'general') + (chosenSt ? `-${chosenSt}` : '');
                pdf.save(`qr-${slug(store().store_id)}-${kind}-${sizeMm}mm.pdf`);
            } catch (e) {
                console.error(e);
                err.textContent = 'Something went wrong while generating the PDF. Try a smaller size or fewer tables.';
                err.hidden = false;
            } finally {
                render();
            }
        });

        render();
    })();
    </script>
    @endif
@endsection
