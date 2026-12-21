# Design tokens: from the HTML prototype to the Flutter app

*Received 2026-12-10 from the session "flutter design token extraction", sent at the user's request ("send this"), then corrected the same day: the main form factor is a **tablet**, not a phone. Reference material: it records a method, not decisions the user has approved. Below the first section, the text is kept as it was sent, with the correction applied (Step 7 replaced; "Tablet" added after Step 8).*

## How it fits this repo (notes added on receipt, not part of the method)

The method was written for a generic Flutter repo (`flutter_app/`, prototype `v1.3`). Where this repo differs:

- **The app** is `apps/pos-terminal/`; its theme is already hand-written in `lib/core/theme/` (`pos_colors.dart`, `pos_tokens.dart`, `pos_theme.dart`), built in T1, and each value's source is listed in [notes-T1.md](./notes-T1.md), "The theme's tokens and their sources". Widgets read roles through `PosTokens.of(context)`, which is the role Step 6's `ThemeExtension` plays.
- **The prototype** is one HTML file, `reference/20261207 - POS Hi-Fi Prototype v0.8 (local preview).html`, with its CSS inline. `docs/**/reference` is git-ignored, so Step 9's "commit the prototype" would need a committed home (for example `apps/pos-terminal/design/prototype/`).
- **Step 1's naming convention is not met.** v0.8's custom properties use short names such as `--accent`, `--accent-soft`, `--bad`, `--b-md`, `--fs-2xl`, `--el-card`, and layout variables such as `--cols` and `--c`. The extractor in Step 2a would stop on the first of them. Until the designers adopt the convention, either the extractor's `TYPES` gets a prefix map for these names (`fs` → font size, `b` → radius, `el` → elevation, …) or syncs follow Step 2b.
- **Screen size.** The prototype is built at 1280×800, the size the correction names, and `reference/screens/` already holds 160 captures at that size. The target device's real dp size still needs checking with `adb` (Step 7).
- **Orientation.** The app already locks landscape: `lib/main.dart` calls `SystemChrome.setPreferredOrientations([landscapeLeft, landscapeRight])`, and the manifest sets `screenOrientation="sensorLandscape"`. Its `targetSdk` is Flutter's default, **36** (Flutter's `FlutterExtension.kt`), so the correction's Android 16 caveat applies: on screens ≥ 600 dp the lock may be ignored, and the layout must survive portrait and split-screen.

## Short answer

Treat the designers' prototype as the only design input. Each time they ship a version, commit it to the Flutter repo, extract its values into `extracted.tokens.json` (generated, never edited by hand), and merge in our own `app.tokens.json` (mobile-only tokens and overrides). Generate Dart from the merged file and use it through `ThemeData` and a `ThemeExtension`. Prototype screenshots are the visual spec. Nothing flows back into the prototype.

Context as sent: designers built an HTML/CSS prototype (no Figma). Our team owns `tokens.json` and builds the Android app in Flutter with vibe coding. The extractor and merge scripts below were tested with PostCSS 8.5 on a sample `tokens.css`: they produce valid DTCG 2025.10 JSON and stop with a clear error on `rgb()` values and on dark-mode values inside `@media`.

## What moves from prototype to app

| What | Moves? | How |
|---|---|---|
| Primitive tokens (`--color-blue-600`, `--space-4`, `--radius-md`) | Yes | By script, into `extracted.tokens.json` for each prototype version |
| Semantic tokens (`--color-primary: var(--color-blue-600)`) | Yes | Kept as aliases `{color.blue-600}` |
| Mobile-only decisions (touch target, elevation, pressed states) | We add them | In `app.tokens.json` |
| Component specs (button height, padding, states) | As a spec only | Via screenshots and Flutter component themes |
| Layout (flex, grid, media queries) | No | Rebuilt by hand from the screenshots |

## Pipeline

```
designers' prototype → committed to design/prototype/ → extract → extracted.tokens.json + extracted.dark.tokens.json
design/prototype/ → screenshots at the device's dp size, landscape first (e.g. 1280×800) → design/screenshots/<version>/
extracted + app.tokens.json → merge (app wins) → tokens.json → generate → app_tokens.g.dart → ThemeData + ThemeExtension → widgets via Theme.of(context)
```

## Repo layout

```
flutter_app/
  design/
    prototype/                     # designers' drop, one commit per version, read-only
    screenshots/v1.3/              # checkout-1280x800.png, ...
    tokens/
      extracted.tokens.json        # generated
      extracted.dark.tokens.json   # generated
      app.tokens.json              # ours, hand-written
      tokens.json                  # merged, generated
    scripts/                       # extract-tokens.mjs, merge-tokens.mjs, sync.sh
  lib/theme/
    app_tokens.g.dart              # generated
    app_theme.dart                 # hand-written: maps tokens into ThemeData
```

## Step 1: agree a CSS convention with the designers

A request; we don't own their CSS.

- All design values in ONE file (`tokens.css`) as custom properties on `:root`.
- A name prefix for each kind of value: `--color-*`, `--space-*`, `--size-*`, `--radius-*`, `--font-size-*`, `--font-weight-*`, `--font-family-*`, `--line-height-*`, `--duration-*`.
- Colours in hex (`#RRGGBB` / `#RRGGBBAA`), sizes in px or rem, durations in ms or s.
- Semantic names point at primitives: `--color-primary: var(--color-blue-600)`.
- Dark mode in a `[data-theme="dark"] { }` block, not inside `@media`.
- Component CSS uses `var(--…)`, not literal values.

## Step 2a: extract with a script

For a prototype that uses CSS variables. It fails loudly on anything it can't map.

```js
// design/scripts/extract-tokens.mjs
// node extract-tokens.mjs design/prototype/tokens.css design/tokens
import fs from 'node:fs';
import postcss from 'postcss';

const TYPES = {
  color: 'color', space: 'dimension', size: 'dimension', radius: 'dimension',
  'font-size': 'dimension', 'font-weight': 'fontWeight', 'font-family': 'fontFamily',
  'line-height': 'number', duration: 'duration',
};
const PREFIXES = Object.keys(TYPES).sort((a, b) => b.length - a.length);
const MODES = { ':root': 'light', '[data-theme="dark"]': 'dark' };
const round = (n) => +n.toFixed(4);

function toPath(name) {
  const prefix = PREFIXES.find((p) => name.startsWith(p + '-'));
  if (!prefix) throw new Error(`--${name}: unknown prefix (expected one of ${PREFIXES.join(', ')})`);
  return [prefix, name.slice(prefix.length + 1)];
}

function parseValue(type, raw) {
  const v = raw.trim();
  const alias = v.match(/^var\(--([\w-]+)\)$/);
  if (alias) return `{${toPath(alias[1]).join('.')}}`;
  let m;
  switch (type) {
    case 'color':
      if ((m = v.match(/^#([0-9a-f]{6})([0-9a-f]{2})?$/i))) {
        const [r, g, b] = m[1].match(/../g).map((h) => round(parseInt(h, 16) / 255));
        const out = { colorSpace: 'srgb', components: [r, g, b], hex: `#${m[1].toLowerCase()}` };
        if (m[2]) out.alpha = round(parseInt(m[2], 16) / 255);
        return out;
      }
      break;
    case 'dimension':
      if ((m = v.match(/^(-?\d*\.?\d+)(px|rem)$/))) return { value: +m[1], unit: m[2] };
      break;
    case 'duration':
      if ((m = v.match(/^(\d*\.?\d+)(ms|s)$/))) return { value: +m[1], unit: m[2] };
      break;
    case 'fontWeight':
    case 'number':
      if (/^\d*\.?\d+$/.test(v)) return +v;
      break;
    case 'fontFamily':
      return v.split(',').map((s) => s.trim().replace(/^["']|["']$/g, ''));
  }
  throw new Error(`Unsupported ${type} value "${v}" (allowed: hex colours, px/rem, ms/s, numbers, var())`);
}

const [src, outDir] = process.argv.slice(2);
const out = { light: {}, dark: {} };
postcss.parse(fs.readFileSync(src, 'utf8')).walkRules((rule) => {
  if (rule.parent.type !== 'root') throw new Error(`${src}: no @media or nesting; put dark values under [data-theme="dark"]`);
  const mode = MODES[rule.selector];
  if (!mode) throw new Error(`${src}: unexpected selector "${rule.selector}"`);
  rule.walkDecls(/^--/, (d) => {
    const [group, name] = toPath(d.prop.slice(2));
    const $type = TYPES[group];
    (out[mode][group] ??= {})[name] = { $type, $value: parseValue($type, d.value) };
  });
});
fs.mkdirSync(outDir, { recursive: true });
fs.writeFileSync(`${outDir}/extracted.tokens.json`, JSON.stringify(out.light, null, 2) + '\n');
fs.writeFileSync(`${outDir}/extracted.dark.tokens.json`, JSON.stringify(out.dark, null, 2) + '\n');
```

Example output:

```json
"color": {
  "blue-600": { "$type": "color", "$value": { "colorSpace": "srgb", "components": [0.102, 0.451, 0.9098], "hex": "#1a73e8" } },
  "primary": { "$type": "color", "$value": "{color.blue-600}" }
}
```

Each token name is its prefix plus the rest of the name, which keeps the tree flat so `--color-primary` and `--color-primary-hover` can't collide. `oklch()` / `rgb()` are rejected until you add a case to `parseValue`.

## Step 2b: when the CSS is full of literal values

Each sync is done by Claude with a person reviewing it. Keep `value-map.json` (literal → token, e.g. `"#1b74e9": "color.blue-600"`) so earlier decisions carry over and later syncs only need decisions on new values. Have Claude list new literals separately, with suggested names.

## Step 3: `app.tokens.json` (ours)

Every entry gets a `$description` saying why it exists. Three kinds of entry:

- **Mobile-only tokens**: touch target 48, elevation, pressed/ripple colours, safe-area padding.
- **Overrides**: a deliberate departure from the prototype; keep these few and tell the designers.
- **Material `ColorScheme` roles the prototype lacks**: `onPrimary`, `surfaceContainer`, `outline`.

```json
{ "size": { "touch-target": { "$type": "dimension", "$value": { "value": 48, "unit": "px" }, "$description": "Material minimum touch target; prototype buttons are 36px" } } }
```

## Step 4: merge (app wins)

Use our own script, so we don't depend on how a generator resolves clashes.

```js
// design/scripts/merge-tokens.mjs
// node merge-tokens.mjs extracted.tokens.json app.tokens.json tokens.json
import fs from 'node:fs';
const isGroup = (o) => o && typeof o === 'object' && !Array.isArray(o) && !('$value' in o);
function merge(base, over) {
  const out = { ...base };
  for (const [k, v] of Object.entries(over)) out[k] = isGroup(v) && isGroup(base[k]) ? merge(base[k], v) : v;
  return out;
}
const [a, b, dest] = process.argv.slice(2);
const read = (f) => JSON.parse(fs.readFileSync(f, 'utf8'));
fs.writeFileSync(dest, JSON.stringify(merge(read(a), read(b)), null, 2) + '\n');
```

For dark mode, merge `extracted.dark.tokens.json` on top of the merged light file to get `tokens.dark.json`. Dark files only list the values that change.

## Step 5: generate Dart

Two options. **Not verified**: whether either one handles the 2025.10 object colour format. Spike both against the merged `tokens.json` first.

- **Style Dictionary v5** (adopted DTCG 2025.10 as its base format, per zeroheight's docs): flat static consts (`flutter/class.dart`), mapped into `ThemeData` by hand. Pick it if iOS or web outputs may be needed later.
- **dtcg_theme** (pub.dev): a `ThemeExtension` with one set of constants per mode, plus a `--check` flag for CI. Pick it if Flutter is the only target.

CSS → Flutter conversions the generator must handle:

- `#RRGGBBAA` → `Color(0xAARRGGBB)`: the alpha byte moves to the front. This is the most common bug.
- px → logical px, 1:1; rem → ×16.
- line-height 24px on 16px text → `TextStyle` `height: 1.5` (a multiplier); letter-spacing in em → × fontSize; weight 600 → `FontWeight.w600`.
- box-shadow, `clamp()`, grid, media queries → translate by hand and compare with the screenshots.

Expected generated shape:

```dart
abstract final class AppTokens {
  static const colorPrimary = Color(0xFF1A73E8);
  static const colorScrim = Color(0x80000000);
  static const space4 = 16.0;
  static const radiusMd = 8.0;
  static const lineHeightBody = 1.5;
  static const sizeTouchTarget = 48.0;
}
```

## Step 6: wire the tokens into the theme

`lib/theme/app_theme.dart`, hand-written once.

```dart
import 'dart:ui' show lerpDouble;
import 'package:flutter/material.dart';
import 'app_tokens.g.dart';

ThemeData buildLightTheme() => ThemeData(
  colorScheme: ColorScheme.fromSeed(seedColor: AppTokens.colorPrimary).copyWith(
    primary: AppTokens.colorPrimary,
    surface: AppTokens.colorSurface,
  ),
  fontFamily: 'Inter',
  textTheme: const TextTheme(
    bodyMedium: TextStyle(fontSize: AppTokens.fontSizeBody, height: AppTokens.lineHeightBody),
  ),
  filledButtonTheme: FilledButtonThemeData(style: FilledButton.styleFrom(
    minimumSize: const Size(0, AppTokens.sizeTouchTarget),
    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppTokens.radiusMd)),
  )),
  extensions: const [AppSpacing(s4: AppTokens.space4, touchTarget: AppTokens.sizeTouchTarget)],
);

@immutable
class AppSpacing extends ThemeExtension<AppSpacing> {
  const AppSpacing({required this.s4, required this.touchTarget});
  final double s4;
  final double touchTarget;
  @override
  AppSpacing copyWith({double? s4, double? touchTarget}) =>
      AppSpacing(s4: s4 ?? this.s4, touchTarget: touchTarget ?? this.touchTarget);
  @override
  AppSpacing lerp(AppSpacing? other, double t) => other == null
      ? this
      : AppSpacing(s4: lerpDouble(s4, other.s4, t)!, touchTarget: lerpDouble(touchTarget, other.touchTarget, t)!);
}

extension AppThemeX on BuildContext {
  AppSpacing get spacing => Theme.of(this).extension<AppSpacing>()!;
}
```

Widgets use `Theme.of(context).colorScheme.primary` and `context.spacing.s4`, never `AppTokens` directly, so light/dark switching and theme animation keep working. Bundle the prototype's font files under `assets/fonts/` (or use `google_fonts`).

## Step 7: capture the visual spec

Capture at the target device's real dp size, landscape first.

```sh
adb shell wm size      # e.g. 2560x1600
adb shell wm density   # e.g. 320  → dp = px × 160 / density = 1280 × 800 dp
python3 -m http.server -d design/prototype 8090 &
npx playwright screenshot --viewport-size="1280,800" http://localhost:8090/checkout.html design/screenshots/v1.3/checkout-1280x800.png
```

Add portrait (800×1280) only if the app supports portrait. Leave out `--full-page` for fixed POS screens. Check what width the designers built the prototype at; if it's desktop width (e.g. 1440), ask them to design at the device's dp size.

Add a page showing each component in every state (disabled, loading, error, empty). Our team writes down what the prototype doesn't cover: pressed state instead of hover, safe areas, keyboard overlap, system back.

## Step 8: guardrails for vibe coding

Add to the Flutter repo's `CLAUDE.md`:

- Never hard-code colours, font sizes, spacing or radii in widgets; use `Theme.of(context)` (`colorScheme`, `textTheme`) and `context.spacing`.
- Never edit `lib/theme/app_tokens.g.dart` or `design/tokens/*.json` except `app.tokens.json`.
- Build screens from `design/screenshots/<version>/`, not from the prototype's CSS.
- A value missing from the tokens goes into `app.tokens.json` with a `$description`, then regenerate.

CI grep:

```sh
! grep -rnE 'Color\(0x|EdgeInsets\.(all|symmetric|only)\([0-9]|fontSize: *[0-9]' lib --include='*.dart' --exclude='*.g.dart' --exclude='app_theme.dart'
```

A `custom_lint` rule is the sturdier long-term version.

## Tablet (from the correction)

### Breakpoint tokens

New, in `app.tokens.json`. The extractor rejects `@media`, so these don't come from the prototype. Material 3 width classes, as dimensions in px: medium **600**, expanded **840**, large **1200**, extra-large **1600**. Large (1200–1599 dp) and extra-large (≥ 1600 dp) are confirmed by Jetpack WindowManager 1.5 / Material 3 Adaptive 1.2 (Oct 2025). The 600/840 values are from memory, so confirm them. A 10–11" tablet in landscape (~1280 dp) is in the **large** class.

```dart
enum WidthClass { compact, medium, expanded, large, extraLarge }

extension WidthClassX on BuildContext {
  WidthClass get widthClass {
    final w = MediaQuery.sizeOf(this).width;
    if (w >= AppTokens.breakpointExtraLarge) return WidthClass.extraLarge;
    if (w >= AppTokens.breakpointLarge) return WidthClass.large;
    if (w >= AppTokens.breakpointExpanded) return WidthClass.expanded;
    if (w >= AppTokens.breakpointMedium) return WidthClass.medium;
    return WidthClass.compact;
  }
}
```

### Layout rules (add to the Flutter `CLAUDE.md`)

- `NavigationRail` or a permanent drawer, not a bottom nav bar.
- Multi-pane layouts (list and detail, catalogue plus cart), not stacked phone routes.
- Cap content widths with tokens (`size.content-max`, `size.dialog-width`); don't use full-width phone buttons.
- Build at 1280×800, and check the smallest supported tablet (e.g. 1024×600) and split-screen.

### Orientation

Decide it explicitly. If the app is landscape-only, use `SystemChrome.setPreferredOrientations([landscapeLeft, landscapeRight])` and drop portrait screenshots. **Unverified**: Android 16 (targetSdk 36) ignores orientation locks on screens ≥ 600 dp, so the layout should still survive portrait and split-screen. Check this against your targetSdk.

### Touch targets

48 dp minimum is unchanged. 56–64 dp primary buttons are a reasonable override for fast checkout taps (opinion, not spec), placed in `app.tokens.json` with a `$description`.

## Step 9: sync each new prototype version

```sh
# design/scripts/sync.sh
set -euo pipefail
node design/scripts/extract-tokens.mjs design/prototype/tokens.css design/tokens
node design/scripts/merge-tokens.mjs design/tokens/extracted.tokens.json design/tokens/app.tokens.json design/tokens/tokens.json
# ...run the chosen Dart generator...
git diff --exit-code design/tokens lib/theme   # CI: fails if anything was stale
```

For each designer release:

1. Commit the new prototype into `design/prototype/` with a message naming the version.
2. Run `sync.sh` and review the diff of `extracted.tokens.json`. It is the changelog of design changes.
3. Check overrides in `app.tokens.json` against changed values.
4. Retake the screenshots into a new version folder and compare with the previous set.
5. Report back to the designers: snapped values, new overrides, anything the extractor rejected.

## How sure this is

- **Spec facts**: DTCG 2025.10 is stable; colour `$value` is an object `{colorSpace, components, alpha?, hex?}`; dimension is `{value, unit}` in px or rem; duration is in ms or s; aliases use `"{group.token}"`.
- **Tested**: the extractor and merge scripts.
- **Not verified**: Style Dictionary v5 / dtcg_theme Flutter output with object colours.
- **Opinion** (the sender's): doing the merge in our own script, and the `[data-theme="dark"]` convention.

## Sources

- https://www.w3.org/community/design-tokens/2025/10/28/design-tokens-specification-reaches-first-stable-version/
- https://www.designtokens.org/tr/2025.10/format/
- https://www.designtokens.org/tr/2025.10/color/
- https://pub.dev/packages/dtcg_theme
- https://help.zeroheight.com/hc/en-us/articles/48049028236187
- https://android-developers.googleblog.com/2025/10/jetpack-windowmanager-15-is-stable.html (the tablet correction)
- https://android-developers.googleblog.com/2025/10/material-3-adaptive-120-is-stable.html (the tablet correction)
- https://developer.android.com/develop/ui/compose/layouts/adaptive/window-size-classes (the tablet correction)
