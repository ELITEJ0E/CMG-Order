# CDP hi-fi UI: plan

*Status: **In progress**. Groups A to D of the parity list are built and merged to `main` (b4ae858f, 2026-11-27); Campaigns are left out (the user, 2026-11-20). The user's decisions are listed first; the rest are defaults, marked, that the user can change.*

The designers' CDP hi-fi prototype v1.0 (17 Nov 2026, `reference/CDP Hi-Fi v1.0/`) replaces the midfi the CDP was built to. This plan rebuilds the CDP's screens on the existing backend, following the Genie design system.

## Decided by the user (2026-11-19)

1. **Start building now.**
2. ~~**The Dashboard is not changed to share UI with the CDP.** The CDP builds its own hi-fi components; nothing forces the Dashboard onto a shared layer.~~ Superseded on 2026-12-01 by [ADR-048](../../adr/048-shared-ui-lives-in-genie-ui.md): a component both apps draw lives in `@genie/ui`; the CDP keeps its own version only where its prototype differs from the design system, listed in [`deviations.md`](./deviations.md). The first piece moved on 2026-12-08 (the user, [feedback item 2](./v11-gaps/feedback.md); built in W16): the Period and Compare filter and the date field, the Dashboard's lifted, used by both apps.
3. **The CDP follows the design system.** The design system is the *Genie Design System* artifact, read from the Dashboard app's code (`apps/dashboard/resources/css/hifi.css` and its components). Where the CDP prototype and the design system disagree, the design system wins: most of the audit's 20 issues (*Genie Hi-Fi Design System* artifact) resolve that way.

## Defaults (not the user's decisions; change any of them)

- ~~**Tokens live in the CDP**~~ and ~~**Components live in the CDP**~~: superseded by [ADR-048](../../adr/048-shared-ui-lives-in-genie-ui.md). The tokens and the components both apps draw move into `@genie/ui`; until each has moved, the CDP's copy (`apps/cdp/resources/css/hifi.css`, `apps/cdp/resources/js/components/`) stays in use.
- **What the design system does not cover** takes the audit's recommendation and was listed in `provisional.md` (removed 2026-12-07 as outdated) until the designers answer: list density, the page header, underline tabs, identity colours, Lifecycle colours, form fields.
- **First page slice:** Members.

## Order

**1. Tokens.** `hifi.css` in the CDP: the design system's tokens, then the midfi variables the `@genie/ui` components read, re-pointed to them (as the Dashboard does), so pages not yet rebuilt already take the hi-fi colours, type and radii.

**2. Shell.** The CDP's own sidebar (the prototype's groups, mapped to the pages that exist), top bar (title, sync status, notifications, the CDP's actions) and page header (title, caption, actions). Replaces the midfi `AppShell` in `CdpLayout`. *Built 2026-11-19: sidebar and top bar (`components/shell/`); the page header comes with the Members slice; what the shell could not build yet is in `provisional.md`.*

**3. Core components**, built as the first pages need them: buttons, inputs, filter pills, card, KPI card, list table (column filters, sort, Edit Columns, Show All), underline tabs, segmented switch, slide-in, toast.

**4. Pages by area, one slice each**, on the existing backend: Members (Member Trends, All Members, profile, Import); Orders; Segments; Campaigns; Vouchers; Loyalty; Settings; Home. Each slice: a short design, the build, a prototype-vs-ours screenshot check, and an entry in `provisional.md` or `deviations.md` for anything kept different.

**5. The CDP form kit** (builder frame, the Pattern Kit's fields), with the first builder slice. The Pattern Kit v1.2 file is not in the drop yet.

**Not UI, so listed separately.** The prototype shows features the backend did not have. Built since, in groups A and D: the Setup guide and the Calendar (A5), Bonus points Vouchers (D4), Referrals (D5), Banners and Pop-ups (D6). Still not built: WhatsApp templates, Message Credits and five Voucher kinds (Buy 1 Free 1, Buy X Get Y, Free item, Bundle, Member price). Each is a product decision before it is a slice. Pages the backend has but the prototype's sidebar does not (Automations, SMS templates, Fake phone) keep a place in the sidebar until decided.

## Still open

- The designers' answers on the audit page; each answer replaces a `provisional.md` entry.
- The Pattern Kit v1.2 file; which Lifecycle page is current (the prototype has four).
- Scope: which of the prototype's new features are in this rebuild.
