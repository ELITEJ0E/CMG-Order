// Writes gallery.html: every before / after screenshot pair, to compare side by side, with a slider, as a difference
// or by flipping between them. Reads what is on disk, so a page missing on one side shows the other side alone.
//
//   node docs/plans/dashboard/mr-screenshots/gallery.mjs && open docs/plans/dashboard/mr-screenshots/gallery.html
//
// capture.mjs runs this after each capture. No dependencies: the difference view is CSS (mix-blend-mode), not a
// canvas, because Chrome will not read pixels from images opened over file://.

import { existsSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const LABELS = ['before', 'after'];

const dirs = (p) => (existsSync(p) ? readdirSync(p).filter((d) => statSync(join(p, d)).isDirectory()) : []);
const manifest = (label) => {
    const file = join(HERE, label, 'manifest.json');
    return existsSync(file) ? JSON.parse(readFileSync(file, 'utf8')) : null;
};

const manifests = Object.fromEntries(LABELS.map((l) => [l, manifest(l)]));
const widths = [...new Set(LABELS.flatMap((l) => dirs(join(HERE, l))))].sort((a, b) => Number(b) - Number(a));

// pages[name] = { shots: { [width]: { before?: path, after?: path } }, path, landedOn: { before?, after? } }
const pages = {};
for (const label of LABELS) {
    for (const width of dirs(join(HERE, label))) {
        for (const file of readdirSync(join(HERE, label, width)).filter((f) => f.endsWith('.png'))) {
            const name = file.slice(0, -4);
            const page = (pages[name] ??= { name, shots: {}, landedOn: {} });
            (page.shots[width] ??= {})[label] = `${label}/${width}/${file}`;
        }
    }
    for (const p of manifests[label]?.pages ?? []) {
        const page = pages[p.name];
        if (!page) continue;
        page.path ??= p.path;
        page.landedOn[label] = p.landedOn;
        if (p.errors?.length) (page.errors ??= {})[label] = p.errors;
    }
}

const data = {
    widths,
    pages: Object.values(pages).sort((a, b) => a.name.localeCompare(b.name)),
    meta: Object.fromEntries(LABELS.map((l) => [l, manifests[l] && { commit: manifests[l].commit, capturedAt: manifests[l].capturedAt }])),
    generatedAt: new Date().toISOString(),
};

const html = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Screenshot Diff</title>
<style>
:root {
  --bg: #f6f6f4; --panel: #ffffff; --ink: #1d1d1b; --muted: #6b6b66; --line: #e3e3de;
  --accent: #2f6fde; --accent-ink: #ffffff; --warn: #b4540a; --warn-bg: #fdf1e4; --stage: #ecece8;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #161615; --panel: #1f1f1d; --ink: #ecece8; --muted: #9a9a94; --line: #33332f;
    --accent: #6b9cf0; --accent-ink: #0d0d0c; --warn: #f0a560; --warn-bg: #3a2614; --stage: #0f0f0e;
  }
}
* { box-sizing: border-box; }
html, body { margin: 0; height: 100%; }
body { background: var(--bg); color: var(--ink); font: 14px/1.45 system-ui, -apple-system, sans-serif; display: grid; grid-template-columns: 260px 1fr; }
aside { border-right: 1px solid var(--line); background: var(--panel); overflow: auto; display: flex; flex-direction: column; }
aside header { padding: 16px; border-bottom: 1px solid var(--line); }
aside h1 { font-size: 15px; margin: 0 0 4px; }
aside .meta { color: var(--muted); font-size: 12px; }
aside nav { padding: 8px; display: flex; flex-direction: column; gap: 2px; }
aside nav button { all: unset; cursor: pointer; padding: 7px 10px; border-radius: 6px; display: flex; justify-content: space-between; gap: 8px; align-items: center; }
aside nav button:hover { background: var(--bg); }
aside nav button[aria-current="true"] { background: var(--accent); color: var(--accent-ink); }
.tag { font-size: 11px; padding: 1px 6px; border-radius: 99px; background: var(--warn-bg); color: var(--warn); white-space: nowrap; }
aside nav button[aria-current="true"] .tag { background: transparent; color: inherit; border: 1px solid currentColor; }
aside footer { margin-top: auto; padding: 12px 16px; color: var(--muted); font-size: 12px; border-top: 1px solid var(--line); }
kbd { font: 11px ui-monospace, monospace; border: 1px solid var(--line); border-radius: 4px; padding: 0 4px; }
main { overflow: auto; display: flex; flex-direction: column; min-width: 0; }
.bar { position: sticky; top: 0; z-index: 2; background: var(--bg); border-bottom: 1px solid var(--line); padding: 12px 20px; display: flex; flex-wrap: wrap; gap: 12px 20px; align-items: center; }
.bar h2 { font-size: 16px; margin: 0; margin-right: auto; }
.bar .route { color: var(--muted); font: 12px ui-monospace, monospace; display: block; font-weight: 400; margin-top: 2px; }
.seg { display: inline-flex; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; background: var(--panel); }
.seg button { all: unset; cursor: pointer; padding: 5px 12px; font-size: 13px; }
.seg button + button { border-left: 1px solid var(--line); }
.seg button[aria-pressed="true"] { background: var(--accent); color: var(--accent-ink); }
.seg button:disabled { opacity: .4; cursor: not-allowed; }
.notice { margin: 16px 20px 0; padding: 10px 12px; border-radius: 8px; background: var(--warn-bg); color: var(--warn); font-size: 13px; }
.stage { padding: 20px; }
.pair { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; align-items: start; }
figure { margin: 0; }
figcaption { font-size: 12px; color: var(--muted); margin-bottom: 6px; text-transform: uppercase; letter-spacing: .04em; }
img { display: block; width: 100%; height: auto; border: 1px solid var(--line); background: var(--panel); }
.missing { border: 1px dashed var(--line); border-radius: 6px; padding: 48px 16px; text-align: center; color: var(--muted); }
.overlay { position: relative; max-width: 1440px; margin: 0 auto; background: var(--stage); }
.overlay img { border: 0; }
.overlay .top { position: absolute; inset: 0 auto auto 0; }
.overlay.diff { background: #000; }
.overlay.diff .top { mix-blend-mode: difference; }
.handle { position: absolute; top: 0; bottom: 0; width: 2px; background: var(--accent); pointer-events: none; }
.handle::after { content: "⟷"; position: absolute; top: 12px; left: 50%; transform: translateX(-50%); background: var(--accent); color: var(--accent-ink); border-radius: 99px; padding: 2px 8px; font-size: 12px; }
.slider-row { max-width: 1440px; margin: 0 auto 12px; display: flex; gap: 12px; align-items: center; color: var(--muted); font-size: 12px; }
.slider-row input { flex: 1; }
.hint { max-width: 1440px; margin: 0 auto 12px; color: var(--muted); font-size: 12px; }
.flip-label { position: absolute; top: 10px; left: 10px; background: var(--accent); color: var(--accent-ink); padding: 2px 10px; border-radius: 99px; font-size: 12px; font-weight: 600; }
@media (max-width: 800px) {
  body { grid-template-columns: 1fr; grid-template-rows: auto 1fr; }
  aside { max-height: 40vh; border-right: 0; border-bottom: 1px solid var(--line); }
  .pair { grid-template-columns: 1fr; }
}
</style>
</head>
<body>
<aside>
  <header>
    <h1>Dashboard screenshots</h1>
    <div class="meta" id="meta"></div>
  </header>
  <nav id="pages"></nav>
  <footer><kbd>↑</kbd><kbd>↓</kbd> page · <kbd>1</kbd>–<kbd>4</kbd> view · <kbd>W</kbd> width · <kbd>Space</kbd> flip</footer>
</aside>
<main>
  <div class="bar">
    <h2 id="title"></h2>
    <div class="seg" id="widths"></div>
    <div class="seg" id="modes"></div>
  </div>
  <div id="notice"></div>
  <div class="stage" id="stage"></div>
</main>
<script>
const DATA = ${JSON.stringify(data)};
const MODES = [['side', 'Side by side'], ['slider', 'Slider'], ['diff', 'Difference'], ['flip', 'Flip']];
const store = { get: (k) => { try { return localStorage.getItem('mr-gallery:' + k); } catch { return null; } },
                set: (k, v) => { try { localStorage.setItem('mr-gallery:' + k, v); } catch {} } };
const fromHash = new URLSearchParams(location.hash.slice(1));
const state = {
  page: fromHash.get('page') ?? DATA.pages[0]?.name,
  width: fromHash.get('width') ?? store.get('width') ?? DATA.widths[0],
  mode: fromHash.get('mode') ?? store.get('mode') ?? 'side',
  split: 50,
  flipped: false,
};
const $ = (id) => document.getElementById(id);
const el = (tag, attrs = {}, ...kids) => { const n = Object.assign(document.createElement(tag), attrs); n.append(...kids); return n; };
const current = () => DATA.pages.find((p) => p.name === state.page) ?? DATA.pages[0];
const shotsOf = (p) => p.shots[state.width] ?? {};
const bothSides = (p, w = state.width) => !!(p.shots[w]?.before && p.shots[w]?.after);

$('meta').textContent = ['before', 'after']
  .map((l) => DATA.meta[l] ? l + ': ' + DATA.meta[l].commit + ' · ' + new Date(DATA.meta[l].capturedAt).toLocaleString() : l + ': no manifest')
  .join('\\n');
$('meta').style.whiteSpace = 'pre-line';

function render() {
  const p = current();
  if (!p) { $('stage').textContent = 'No screenshots found.'; return; }
  state.page = p.name;
  history.replaceState(null, '', '#' + new URLSearchParams({ page: p.name, width: state.width, mode: state.mode }));
  store.set('width', state.width); store.set('mode', state.mode);

  $('pages').replaceChildren(...DATA.pages.map((q) => {
    const s = q.shots[state.width] ?? {};
    const tag = s.before && s.after ? null : s.after ? 'after only' : s.before ? 'before only' : 'none';
    const b = el('button', { onclick: () => { state.page = q.name; state.flipped = false; render(); } }, el('span', { textContent: q.name }));
    if (tag) b.append(el('span', { className: 'tag', textContent: tag }));
    b.setAttribute('aria-current', q.name === p.name);
    return b;
  }));
  $('pages').querySelector('[aria-current="true"]')?.scrollIntoView({ block: 'nearest' });

  const route = p.path ? p.path + Object.entries(p.landedOn).filter(([, to]) => to && to !== p.path.split('?')[0]).map(([l, to]) => '  →  ' + to + ' (' + l + ')').join('') : '';
  $('title').replaceChildren(p.name, el('span', { className: 'route', textContent: route }));

  $('widths').replaceChildren(...DATA.widths.map((w) => {
    const b = el('button', { textContent: w + ' px', onclick: () => { state.width = w; render(); } });
    b.setAttribute('aria-pressed', w === state.width);
    return b;
  }));
  const both = bothSides(p);
  $('modes').replaceChildren(...MODES.map(([m, label], i) => {
    const b = el('button', { textContent: label, title: 'Key ' + (i + 1), disabled: m !== 'side' && !both, onclick: () => { state.mode = m; render(); } });
    b.setAttribute('aria-pressed', (both ? state.mode : 'side') === m);
    return b;
  }));

  const notes = [];
  if (!both) notes.push('Only one side was captured at ' + state.width + ' px, so the overlay views are off for this page.');
  for (const [l, errs] of Object.entries(p.errors ?? {})) notes.push(l + ': ' + errs.length + ' browser error(s): ' + errs.slice(0, 3).join(' · '));
  $('notice').replaceChildren(...notes.map((n) => el('div', { className: 'notice', textContent: n })));

  const s = shotsOf(p);
  const mode = both ? state.mode : 'side';
  const img = (label, extra = {}) => el('img', { src: s[label], alt: p.name + ' ' + label, loading: 'lazy', ...extra });
  const stage = $('stage');

  if (mode === 'side') {
    const fig = (label) => el('figure', {}, el('figcaption', { textContent: label }), s[label] ? img(label) : el('div', { className: 'missing', textContent: 'No ' + label + ' shot at ' + state.width + ' px' }));
    stage.replaceChildren(el('div', { className: 'pair' }, fig('before'), fig('after')));
  } else if (mode === 'slider') {
    const top = img('after', { className: 'top' });
    const handle = el('div', { className: 'handle' });
    const box = el('div', { className: 'overlay' }, img('before'), top, handle);
    const range = el('input', { type: 'range', min: 0, max: 100, value: state.split });
    const apply = () => { state.split = +range.value; top.style.clipPath = 'inset(0 0 0 ' + state.split + '%)'; handle.style.left = state.split + '%'; };
    range.oninput = apply; apply();
    box.onpointermove = (e) => { if (e.buttons !== 1) return; const r = box.getBoundingClientRect(); range.value = ((e.clientX - r.left) / r.width) * 100; apply(); };
    box.onpointerdown = (e) => { box.setPointerCapture(e.pointerId); box.onpointermove(Object.assign(e, { buttons: 1 })); };
    stage.replaceChildren(el('div', { className: 'slider-row' }, 'before', range, 'after'), box);
  } else if (mode === 'diff') {
    stage.replaceChildren(
      el('p', { className: 'hint', textContent: 'Black where the two shots match; anything bright changed. Shots are aligned at the top left, so a taller page shifts everything below the change.' }),
      el('div', { className: 'overlay diff' }, img('before'), img('after', { className: 'top' })),
    );
  } else {
    const label = state.flipped ? 'before' : 'after';
    stage.replaceChildren(
      el('p', { className: 'hint', textContent: 'Click the shot or press Space to flip between before and after.' }),
      el('div', { className: 'overlay', style: 'cursor:pointer', onclick: () => { state.flipped = !state.flipped; render(); } }, img(label), el('span', { className: 'flip-label', textContent: label })),
    );
  }
}

document.addEventListener('keydown', (e) => {
  if (e.target.matches?.('input') && e.key.startsWith('Arrow') && !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
  const i = DATA.pages.findIndex((p) => p.name === state.page);
  if (e.key === 'ArrowDown' || e.key === 'j') { state.page = DATA.pages[Math.min(i + 1, DATA.pages.length - 1)].name; state.flipped = false; }
  else if (e.key === 'ArrowUp' || e.key === 'k') { state.page = DATA.pages[Math.max(i - 1, 0)].name; state.flipped = false; }
  else if (/^[1-4]$/.test(e.key)) state.mode = MODES[+e.key - 1][0];
  else if (e.key === 'w') state.width = DATA.widths[(DATA.widths.indexOf(state.width) + 1) % DATA.widths.length];
  else if (e.key === ' ' && state.mode === 'flip') state.flipped = !state.flipped;
  else return;
  e.preventDefault();
  render();
});
// A link or back / forward that only changes the hash does not reload the page.
window.addEventListener('hashchange', () => {
  const h = new URLSearchParams(location.hash.slice(1));
  state.page = h.get('page') ?? state.page;
  state.width = h.get('width') ?? state.width;
  state.mode = h.get('mode') ?? state.mode;
  render();
});
render();
</script>
</body>
</html>
`;

writeFileSync(join(HERE, 'gallery.html'), html);
const paired = data.pages.filter((p) => widths.some((w) => p.shots[w]?.before && p.shots[w]?.after)).length;
console.log(`wrote gallery.html: ${data.pages.length} pages, ${paired} with both before and after`);
