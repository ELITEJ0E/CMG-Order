# Slice V12 map: Promo codes, the CDP side (V12a staff side, V12b collecting)

Worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`, branch `feature/cdp-voucher-builder-v11`. Paths are under `apps/cdp/` unless they start with `docs/`. P/ is `docs/plans/customer-data-platform/reference/CDP Prototype v1.1/` (read-only symlink). Screens: `screens/v11-promo-1-builder.png`, `-2-add-codes.png`, `-3-codes-tab.png` beside this file. Read `plan.md`, `notes-V3.md`, and **`notes-V7.md` and `notes-V11.md` first**: V7 (create lands Ready/Scheduled, Save as Draft) and V11 (Direct to Wallet) change the builder's Distribution step and how a Voucher's way is stored before this slice starts. Line numbers below are from before V7 and V11: find each place by its anchor.

**Split.** Too large for one builder. **V12a** (staff side): the data model, codes made, the builder's Promo Code, the Voucher page (Codes tab, header, Terms' Distribution, Ready check, Profile), Add Voucher Codes, the codes download, the Change Log, deviations. **V12b** (collecting): `IssueSource::promoCode`, the collect service, the consumer endpoint and its errors, the wrong-code lock, consumer contract v0.25, OpenAPI. V12a's Used and New Members read copies under each batch's issue, so they are 0 until V12b. V12b starts once V12a is committed.

## The requirement (C5; HITL 108 answered "build them")

The CDP gets v1.1's promo-code Vouchers. **Key design:** a code is never taken at the till. The Member types it in the app, the CDP puts a copy of the Voucher in their Wallet (`VoucherWallets::addCopy`), and the copy is held and used as any other (consumer contract §3.5). That is why HITL 108's worry, that the POS contract takes no code, does not apply: neither the POS contract nor the hold changes.

## v1.1, exactly

**Builder** (P/voucher-builder.html):
- :335 tile "Promo Code" / "Members enter a code in the Mobile App."
- :347-370 `codeForm()`, a section titled "Promo Code":
  - Tabs "Shared Code" | "Unique Codes" (:360). The default is Shared (`codeKind:'general'`, :19).
  - **Shared:**
    - hint "One code for everyone, for posters, social posts and SMS.";
    - field "Code" (maxlength 16; typed in capitals, anything other than A-Z and 0-9 dropped as typed, :535);
    - a "Suggest" button: the name's capitals and digits, words joined, the first 12 characters, or "HHMEMBER" when that is shorter than 4 (:72-73);
    - when there is no total cap, a warn notice "A shared code can spread beyond your members. Set a total cap in Limits."
  - **Unique:**
    - hint "Each code works once, for one member. For flyers, partners and influencers.";
    - "How Many Codes" (number, default 500);
    - "Prefix (Optional)" (maxlength 6, placeholder "HH", default "HH");
    - "Suffix (Optional)" (maxlength 6, placeholder "MY");
    - an info notice "**Example codes:** X, Y, Z. Download the full list from the voucher page once saved.";
    - a code is prefix + 6 characters from `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` + suffix, no dash (:76-77, voucher.html:240).
  - "Who Can Collect the Code": tabs "Any Member" | "New Members Only" | "Existing Members Only". The hint shows for the last two only: "Joined after the code goes live." / "Joined before the code goes live."
  - Rule card "How Promo Codes Work", each row's key and text:
    - "Where Members Enter It": "In the Mobile App, under Vouchers."
    - "Who Can Enter It": "Signed in members with a verified phone number."
    - "Once per Member": "Each member adds it once; Limits then apply."
    - "Pausing": "Pausing the voucher stops the code at once." (Shared) or "Pausing the voucher stops every unused code." (Unique)
    - "Wrong Codes": "Five in a row lock code entry for 15 minutes."
- Errors (:184-185):
  - "Use 4 to 16 letters or numbers, no spaces."
  - "This code is already used by {Voucher name}." (any Voucher, :144)
  - "Enter between 1 and 100,000 codes."
- Summary rail (:427-428): "Promo code", sub "N unique codes", or the code, or "Code not set".
- Review (:83): "Promo code (500 unique codes, e.g. HHK7M2QP)" or "Promo code (TEATIME50)".
- Estimated Cost (:382): for Unique, N "single-use codes"; for Shared, the total cap's "uses, the total cap".
- Duplicate (:32) copies every Promo Code setting except a shared code, which starts blank.

**Voucher page** (P/voucher.html):
- :26 tabs for a promo Voucher: Performance, Terms, Codes, and Campaigns only when something carries it.
- :35 and :266 the header's and the Ready check's main action is "Add Codes".
- :50 a shared code shows as a mono chip after the stage chip.
- :233 the Terms tab's Distribution row is "Promo code", linking to the Codes tab: the code, or "N single-use codes".
- :198 Profile adds "New Members" (tip "Uses on a member's first order.").
- :254/:261 the Ready check reads "**Promo code scheduled** active from {date}", or "**No code batch active yet** add or share a code to start redemptions".
- :242-245 the Codes tab:
  - a card "Code Batches", sub "One batch per place the code is shared";
  - columns Batch, Kind of Code, Codes, Used, New Members. The screenshot shows sort arrows on Codes, Used and New Members;
  - newest batch first. Row text:
    - a shared code: Batch "TEATIME50", Kind "One code for all members", Codes "One code";
    - a unique batch from Add Codes: Batch "HH (Instagram), e.g. HHK7M2QP", Kind "Unique single-use codes", Codes N;
    - the builder's unique batch: "First batch, e.g. HHK7M2QPMY".
  - **There is no download control.** The builder's notice promises one (:357).

**Add Voucher Codes** (P/add-voucher-codes.html:14-32): codes are only generated. There is no upload or paste.
- Crumb "Back to {name}", back to `?tab=codes`. Title "Add Voucher Codes".
- Card "New batch of codes" / "One batch per place the voucher is shared, so each can be told apart".
- Three sections, each with a title, its description, the field's label and the field:
  - "Where it will be shared" / "The place these codes will be shared." / field "Where it will be shared": a dropdown of Instagram, Facebook, TikTok, Influencer, Posters, Other (default Instagram).
  - "Number of codes" / "A whole number from 1 to 100,000." / field "How many codes", default 500.
  - "Code prefix" / "Letters or numbers, up to 6, at the start of every code in the batch." / field "Prefix (Optional)", default the Voucher's prefix or "HH". No suffix.
- Footer: "Cancel" and "Create Codes".
- Errors:
  - "Enter how many codes to create."
  - "Enter a whole number from 1 to 100,000."
  - "Use letters or numbers only, up to 6."
- Leaving with changes asks first. The batch is always unique single-use codes, even on a shared-code Voucher.
- After Create, the flash reads "{N} codes created; the new batch is at the top of Code Batches", with a link to `?tab=codes`.

P/add-codes.html is the self-promote Campaign's twin: **not in this slice**.

## Data model (V12a; customer database migration `2026_12_1x_000000_voucher_promo_codes.php`; tests only, not the dev database)

- **`vouchers`** gains the builder's Promo Code settings, as terms (add them to `Voucher::TERMS`, `Terms`/`toArray`, casts and `@property`):
  - `promo_kind` (`shared` | `unique` | null);
  - `promo_code` (string 16, the shared code, in capitals);
  - `promo_count` (int);
  - `promo_prefix` and `promo_suffix` (string 6);
  - `promo_who` (`any` | `new` | `existing`, default `any`).

  A check constraint: `promo_kind` is set exactly when the Voucher's way is Promo Code. V11 decides how the way is stored: if it is a `distribution` column, add the value `promo_code`. A partial unique index on (`tenant_id`, `promo_code`) where it is not null.
- **`voucher_code_batches`**:
  - `id`, `tenant_id`, `voucher_id` (foreign key on delete cascade, as a Draft's delete removes it);
  - `kind` (`shared` | `unique`);
  - `place` (null for the builder's first batch; else `instagram|facebook|tiktok|influencer|posters|other`);
  - `prefix`, `suffix`, `codes` (count), `created_by`, `created_at`.
- **`voucher_codes`**:
  - `id`, `tenant_id`, `batch_id`, `voucher_id`;
  - `code` (string 18, capitals);
  - `member_voucher_id` (uuid, null) and `collected_at` (null): set for a unique code once collected. A shared code's row never gets them: its collections are the copies under its batch's issue.

  `unique(tenant_id, code)`: **a code is unique per Tenant, forever**, across every Voucher, ended ones included, so an old poster never lands on a new Voucher.
- **Case rule:** codes are stored in capitals. A code typed by staff or a Member is normalised as `Referrals::normalise` (`app/Customer/Referrals/Referrals.php:588`: capitals, spaces and dashes dropped) before it is checked. Reuse it, or move it to a shared helper.
- **Who collected, and when:** each collect is a `member_vouchers` row under the batch's running Offer Issue (V12b). `issued_at` is when, `member_id` is who. A unique code also points at its copy.
- **Making codes:** a new `app/Customer/Vouchers/VoucherCodes.php`:
  - `firstBatch(Voucher, int $userId)` makes, from the `promo_*` columns, either the shared code's one row or `promo_count` unique codes. Call it in the same transaction wherever V7 makes a Voucher live: created Ready or Scheduled, or a Draft finished. Read `notes-V7.md` for where.
  - Before the first copy, a save that changes `promo_*` deletes the first batch and makes it again. After the first copy, the terms are fixed (D9).
  - `addBatch(Voucher, place, count, prefix, userId)`.
  - Generation: random from the 32-character alphabet in chunks of 1,000, `insert ... on conflict do nothing`, topped up until N. 100,000 rows run in the request (a few seconds); no job.
  - `rows(Voucher)` gives the Codes tab: per batch, its codes; Used (copies under its issue with status used, tests left out); New Members (those uses on the Member's first order: reuse `VoucherPerformance::uses`'s `returning` SQL, :226-233, or extract it).
- **Stage:** in `VoucherStages::rewarded` (`app/Customer/Vouchers/VoucherStages.php:47-78`), a Voucher with a code batch counts as given. A live promo Voucher is then Running from its first day, not Ready (v1.1 `notYet`).

## V12a: staff side

**Builder** (`resources/js/pages/Vouchers/Edit.vue`, Distribution):
- Anchors:
  - the `ways` computed under the comment "Distribution (v1.1's step 5)" (≈ :263-274; `promo`'s `why: 'Not available yet'`);
  - `<FormSection v-if="stepped && step === DISTRIBUTION" :title="__('Distribution')">` (≈ :1055-1067);
  - the step's checks `needs.distribution` (≈ :550);
  - `reviewRows`' Distribution (≈ :665);
  - `summary`'s Distribution row (≈ :436);
  - `<BuilderSummary ... :distribution=` (≈ :1112);
  - `<EstimatedCost` (≈ :1115).
- Make Promo Code choosable. Under the grid, a second `FormSection` titled "Promo Code" holds v1.1's `codeForm()` above:
  - `components/page/SegmentedSwitch.vue` for the tabs, as Who Can Use It does (Edit.vue:879);
  - `AffixInput`/`.inp` for the fields;
  - the notices as the 40% warning's markup.
- Suggest's fallback is the Tenant's initials (`page.props.tenantName`) + "MEMBER", as v1.1's "HHMEMBER". The prefix's default is those initials too.
- `EstimatedCost.vue` gains an optional audience, `{ n, who }`: N "single-use codes", or the cap's "uses, the total cap".
- Server (`app/Customer/Vouchers/Http/SaveVoucherRequest.php`, `rules()` :59, `after()` :114, `voucherAttributes()` :155):
  - required by kind, with v1.1's messages;
  - the shared code: `^[A-Z0-9]{4,16}$` after normalising, not in `voucher_codes` nor another Voucher's `promo_code`; the error names that Voucher.
- `copy()` (`VouchersController.php:246`) blanks `promo_code`.

**Voucher page**:
- `VouchersController::show` (`app/Customer/Vouchers/Http/VouchersController.php:154-205`):
  - the tab allowlist (:156) adds `codes`;
  - a lazy `codes` prop (`fn () => $tab === 'codes' ? $codes->rows($voucher) : []`);
  - `details()` (:415) adds `promo: {kind, code, count} | null`;
  - `distribution()` (:431-470) adds a row `{source: 'promo_code', name: <code or count>}` for a promo Voucher before any collect, as a Reward in the shop has.
- `resources/js/pages/Vouchers/Show.vue`:
  - `tabs` (:208-213): Codes after Terms, for a promo Voucher only;
  - `props.tab` type (:80);
  - `primary` (:137-152): a new `'codes'` for a promo Voucher, not ended, for staff who manage it, as an "Add Codes" `<Link>` (:507-517, and the Ready check's actions :594-598);
  - the shared-code chip in RecordHead's `#chips` (:498-500);
  - `distributionRows` (:473-485): "Promo code", linking to `?tab=codes`;
  - the Codes panel beside the Campaigns panel (:798):
    - `Panel` "Code Batches" / "One batch per place the code is shared", `panel-class="list-card"`;
    - a `data-tbl` with `SortTh` and `tableSort.ts` (`components/page/`) on Codes, Used and New Members;
    - batch labels as v1.1, "e.g." from a real code of the batch;
    - an empty state if there are none.
- `components/vouchers/ReadyCheck.vue` (:50-90): v1.1's two promo lines.
- Profile (Show.vue ≈ :704-745, controller `profile`): "New Members" for a promo Voucher.
- `resources/js/vouchers.ts`:
  - `issueSourceLabel` (:202) gains `promo_code: __('Promo code')`, and `VoucherIssueSource` (`types/cdp.ts:836`) gains it too;
  - `sentInCampaigns` (:158) is unchanged.

**Download (call, deviation row):** a "Download" button per unique batch in the last column, for staff who manage Vouchers. It returns a CSV of Code, Collected (Yes/No), Collected On (Malaysian date), named `{voucher}-{batch}-codes.csv`, streamed as `TransactionsController::export` (`app/Customer/Orders/Http/TransactionsController.php:75-91`). The CSV holds no Member data.

**Add Voucher Codes:**
- `resources/js/pages/Vouchers/Codes/Create.vue` on `CdpLayout`, `Panel` and `FormSection`, with the footer `.card-f` (`card-f-r`: Cancel, "Create Codes"), as `pages/Members/Imports/Create.vue:246-470`.
- Leaving with changes asks first: `useUnsaved` (`@/unsaved`, as Edit.vue:455).
- A new `app/Customer/Vouchers/Http/VoucherCodesController.php` with `create`, `store` (redirects to `vouchers.show` with `tab=codes` and v1.1's flash text) and `download`.
- Routes in the manage group (`routes/web.php:143-157`): `GET /vouchers/{voucher}/codes/create`, `POST /vouchers/{voucher}/codes`, `GET /vouchers/{voucher}/codes/{batch}/download`, each `whereNumber`.
- An ended Voucher is refused. A paused one may add codes, as v1.1.

**Change Log:**
- `voucher.create`/`update` log the `promo_*` terms through `LOGGED` (:55). Add FIELDS in `resources/js/changes.ts` (≈ :166-195):
  - Promo code kind;
  - Promo code;
  - Codes;
  - Prefix;
  - Suffix;
  - Who can collect, with words Any member / New members only / Existing members only.
- Add Codes records `voucher.codes_add` (`ChangeLog::record`, `app/Customer/Changes/ChangeLog.php:31`) with `place`, `codes` and `prefix`. Its ACTIONS text (≈ :529): "Added :count codes to :name (:place)".
- A download is not logged (not a change).

**Docs:**
- `deviations.md` row 84 (Voucher builder: Distribution): Promo Code is now choosable, so narrow the row to whatever V7 and V11 leave.
- Add a row: "A Voucher's Codes tab: Download", reason "the builder promises the full list (`voucher-builder.html:357`); unique codes are handed out by staff".
- Rows 41 and 98 say "no Voucher has a code until HITL 108": leave them for V6, and note it in your notes. v1.1's Code there is the Voucher's own code.
- HITL 108 in `docs/plans/customer-data-platform/hitl.md:116` and `hitl-details.md:649`: Answer "(the user, 2026-12-10) build them (voucher builder C5, V12)".
- A new ADR (the next free number) on promo codes: a code collects a copy into the Wallet; the POS takes no code. Add a line to ADR-041's Consequences linking it.

## V12b: collecting a code (consumer API)

- `app/Customer/Offers/IssueSource.php`: `promoCode(int $batchId, string $label)`, kind `promo_code`, key `code-batch:{id}`. It is a running issue per batch, as `reward` is (`addCopy`'s `firstOrCreate`). `offer_issues.source` is a string of 20, which fits.
- `app/Customer/Vouchers/CollectPromoCode.php`, modelled on `app/Customer/Rewards/ExchangeReward.php:31-95` (a transaction, the Voucher locked, a check for each case with its own `ApiProblem`, then `addCopy`). Checks, in this order:
  1. **The wrong-code lock.** Five wrong codes in a row lock the Member for 15 minutes. Key `promo:{tenant}:{member}` on `RateLimiter`, as `app/Customer/Otp/OtpChallenges.php:146-168`. A right code clears the count. A locked Member gets `429 promo_code_locked` with `Retry-After`, checked before the code.
  2. **Find the code** in `voucher_codes`. None, or its Voucher a Draft: `404 promo_code_unknown`, which counts a wrong try. No other refusal counts.
  3. **Its Voucher's state:** ended or past its last day `409 promo_code_expired`; paused `409 promo_code_paused`; first day still to come `409 promo_code_not_started` (with `starts_on`).
  4. **A unique code** already collected by another Member: `409 promo_code_used`.
  5. **Once per Member:** the Member already holds a copy of this Voucher got by any of its codes (a `member_vouchers` row whose issue source is `promo_code`): `409 promo_code_already_collected`. This covers the same unique code collected twice.
  6. **Not eligible:** `409 promo_code_not_eligible` with `reason`:
     - `new_members_only` or `existing_members_only`: the Member's `created_at` against the moment the code went live, the later of its batch's `created_at` and the Voucher's first day at 00:00 Malaysian time (open question 1);
     - `member_not_eligible`: Who Can Use It, `VoucherEligibility::allows`.
  7. **Limits:** `409 promo_code_limit_reached` with `limit` `total` (`copiesLeft() === 0`) or `per_member` (a stored `cap_per_member`). Make `VoucherWallets::underMemberCap` (`app/Customer/Vouchers/VoucherWallets.php:244`) reachable through a public `atMemberLimit(Voucher, string)`.
  8. Then `addCopy(..., IssueSource::promoCode(...))`. For a unique code, set `member_voucher_id` and `collected_at` under `lockForUpdate` on the code row.
- **Endpoint:** in `routes/consumer.php`'s `vouchers_app_only` group (:64-68), `POST members/{member}/voucher-codes` `{ code }`, method `collect` on `app/Customer/Consumer/Http/VouchersController.php`. Use the `#[RespondsWithProblem]` attributes as `hold` does (:53-64), and a `CollectPromoCodeRequest` (`code` required, string, at most 40 before normalising). The `201` answers the copy's Voucher as the Wallet lists it (`WalletVoucherResource`, from `Wallet::list` (`app/Customer/Vouchers/Wallet.php:23`) for that Voucher, no order) plus `member_voucher_id`. Idempotency-Key as every POST.
- **No extra phone check:** a Member Token proves the phone (ADR-030), so "verified phone" is met.
- **Consumer contract** (`docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`):
  - title line to v0.25;
  - a v0.25 entry in its style, above v0.24 (:40): "the app's code-entry box";
  - the flow block (:131-139) gains the endpoint;
  - §3.5 a new item: the app's Vouchers screen has a box to enter a code; each refusal and what to show; the copy then shows in the Wallet;
  - §4's error codes.
- **OpenAPI:** `php artisan scramble:export --api=consumer` (`tests/Feature/Api/ContractTest.php:62-71`).
- The app team must hear of v0.25 (plan Handoff).

## Tests (helpers in `tests/Pest.php`: `makeVoucher` :511, `copyOf` :558, `orderOn` :569, `appPost` :496, `appGet` :488, `signInWithRoles` :94, `enableLoyalty` :285)

**V12a**
- A new `tests/Feature/Vouchers/PromoCodesTest.php`:
  - create shared and unique (validation messages; a code taken by another Voucher, ended included; normalising "tea time-50" → "TEATIME50");
  - the first batch made when it goes live: N codes, unique, alphabet, prefix and suffix;
  - a Draft save makes no codes (per V7);
  - an edit before the first copy remakes the batch;
  - `copy` blanks the shared code;
  - Add Codes: validation, the batch, the Change Log row, refused when ended;
  - the download's CSV;
  - Codes tab rows: labels, Used, New Members from `orderOn` uses;
  - the stage is Running, not Ready.
- Extend `VoucherPageTest.php` (:84 pattern) for the `codes` tab prop and `distribution`.
- Vitest for any new `vouchers.ts` helper (labels, example codes).
- Journey `tests/ui/specs/journeys/vouchers.spec.ts`: build a unique-code Voucher → its page → Codes → Add Codes → the batch at the top. Seed in `tests/ui/database.php` as `storedTermsVouchers` does.

**V12b**
- A new `tests/Feature/Consumer/PromoCodesTest.php`, modelled on `RewardsTest.php`. For each code above:
  - the copy in the Wallet (`appGet` wallet) under a `promo_code` issue;
  - a unique code twice, by two Members;
  - a shared code for many Members up to `cap_total`;
  - new and existing on either side of the live moment;
  - Who Can Use It Tiers;
  - paused, ended, not started;
  - the fifth wrong code locks and a right one clears (`travel` 15 minutes);
  - an Idempotency-Key retry gives one copy;
  - the copy holds and uses as any (`VouchersTest.php` hold);
  - `403` for the mini program.
- `ContractTest.php` stays green after the export.

## Checks

- Pint, `pnpm types:check`, `pnpm lint:check`, `pnpm test`.
- `composer test`: 2 CheckDemoTenant arch failures are on main already.
- The vouchers journey.
- `tests/Arch/CustomerApiTest.php`: the new classes stay in `App\Customer`.
- Do not migrate the dev database, and do not start or stop servers.
- Keep `notes-V12a.md` / `notes-V12b.md` beside this file.

## Calls made (with reasons)

- **Collecting puts a copy in the Wallet.** The POS and the hold do not change, so HITL 108's blocker is gone.
- **Codes are unique per Tenant forever, in capitals, typed loosely** (spaces, dashes and case ignored), as referral codes are.
- **One copy per Member per Voucher by code.** v1.1's "Each member adds it once"; a copy is one use in the CDP, so Limits then apply as caps.
- **Only unknown codes count toward the lock.** A real but used or expired code is not a guess.
- **Codes are generated in the request,** with no job: 100,000 rows in chunks take seconds, and the page needs no progress state.
- **A shared-code Voucher's Add Codes makes unique codes,** as v1.1.
- **The download is ours,** with a deviation row.
- **Campaigns tab:** unchanged (shown always). v1.1 hides it when nothing carries the Voucher; leave that for V6.

## Open questions (each with the default the build takes)

1. **When "the code goes live"** for New and Existing Members Only. Default: the later of its batch's creation and the Voucher's first day (00:00 Malaysian time), so a batch added later for Instagram counts Members new since then. Other way: the Voucher's first day for every batch. Low stakes; a call unless the user says otherwise.
2. **Does the user want the app team told before V12b is built,** or after? Default: build V12b to the contract as written, and send v0.25 to the app team with V13's change (plan Handoff). This is the only question that needs the user.
