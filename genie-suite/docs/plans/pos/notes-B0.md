# B0 notes: Direction

Docs only. Nothing committed; no code touched.

## What changed, file by file

- **docs/adr/051-the-pos-is-built-in-genie-suite.md** (new). ADR-049 and the other number the row named are taken: the branch has 049 (direct-to-wallet vouchers) and 050 (pos devices sync), and main has a second 050 (promo-code vouchers) and nothing after it, so the next free number is 051. Decides: two apps (`apps/pos`, `apps/pos-terminal`), three APIs with their own callers, the `pos` Entitlement and PIN sign-in, the CDP only as its contract stands, the pipeline reading through the API. Links ADR-050, not repeating it. Considered options: another team's service, a web app, the client in the pnpm workspace.
- **docs/adr/050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md**: its Related line "ADR-049 (the POS plan's B0)" now links ADR-051.
- **docs/PRODUCT.md**: POS row in the Products table (stage: in this repo, built to the prototype); a Now bullet "POS to a first outlet" (open: hardware, acquirer, MyInvois, the Back Office taking over menu, Outlets and staff).
- **CONTEXT-MAP.md**: POS is no longer "(external service)" and links `apps/pos/CONTEXT.md`. Relationships: POS to CDP no longer claims checkout Voucher and points redemption (call C3: not built); the pipeline entry now says the pipeline reads the POS's pipeline API into `raw_<slug>_genie` (was `raw_genie_pos`, wrong); Back Office to POS now says the admin API and service token exist (B3a), not "not built".
- **README.md**: `apps/pos` and `apps/pos-terminal` in the layout and the Apps table (:8004, `genie_pos`); `bin/dev pos` in Run; the app's Flutter tests in Test.
- **docs/ARCHITECTURE.md**: POS row in the data table; the POS's three APIs and the pipeline reading them; port 8004 and Reverb 8085; logins `pos_owner` and `pos_app`; staff identity (PIN, the service clients); `genie-auth` and `packages/testing` used by the POS; the app's tests not in the pnpm run.
- **AGENTS.md** (`CLAUDE.md` links to it): the `apps/pos` line gains the database, the glossary and ADR-051.
- **apps/pos/CONTEXT.md**: added a Language section: Device, Counter, Catalogue, Business day, Command, Training mode, Tax invoice, each grounded in ADR-050 and the app's README.
- **CONTEXT.md** (root): no change needed. It already names the `pos` Entitlement and that the POS has no Roles.

## Done by hand in place of context-reviewer

Read PRODUCT, CONTEXT-MAP, root CONTEXT, apps/pos/CONTEXT, AGENTS, README, ARCHITECTURE against bin/dev, bin/setup, infra/postgres, the Keycloak README, data-pipeline/genie and apps/pos. Drift found and fixed is above.

## Judgments left open

1. **Name.** The CDP glossary's POS entry says avoid "Genie POS"; the row's ADR title uses it, so the ADR title keeps it, and PRODUCT and the map say "POS". Rename the ADR title if you want them to agree.
2. **Brand.** Root CONTEXT.md says Beely is the name on the Back Office, Dashboard and CDP. Whether the POS carries the Beely brand is a product call; I left that line alone.
3. **apps/cdp/CONTEXT.md** (outside my list) says POS = "its terminals and its backend service" and defines Avoid: Genie POS, till. Consistent enough, but "terminals" and my "Device" differ; reconcile if wanted.
4. **apps/pos/README.md** (outside my list) still says "The client (a web app on a tablet, a native app, or something else) is not chosen yet": stale, the app is Flutter on Android. Fix it in the next slice that touches that file.
5. **plan.md** row B0 still says "ADR-049" and "context-reviewer"; its log should say ADR-051. Not edited (the coordinator owns the plan).
6. **ADR status and date.** I dated it 2026-12-10, the day of the user's two decisions; its Status quotes them. PRODUCT.md is still marked draft, unconfirmed by the user, so the POS row and Now bullet are unconfirmed too.
7. **Merge with main.** Main has newer edits to PRODUCT.md, CONTEXT-MAP.md, CONTEXT.md, README.md; expect small conflicts in the Products table and Apps table when this branch merges. Main's 050 duplicate (promo-code vouchers) is not mine to renumber.
8. **From the plan, still to move before it is deleted** (CLAUDE.md, "Plans"): the calls C1 to C8 are in no ADR except what ADR-050 and ADR-051 cover (C1, C2, C3, C7 are covered in part). C4 (SST on takeaway, service charge on dine-in), C5 (refund to the original tender) and C8 (split rounding) are business rules awaiting PM confirmation (C4), so I did not make them ADRs; they belong in an ADR or `apps/pos/CONTEXT.md` once confirmed. Ports and logins are moved. Reverb on :8085 is in ARCHITECTURE; the staging port is not known.
9. **Not checked:** whether `bin/dev` starts Reverb (it starts the queue worker; Reverb is in `composer dev`), so ARCHITECTURE says Reverb starts with `composer dev`.
