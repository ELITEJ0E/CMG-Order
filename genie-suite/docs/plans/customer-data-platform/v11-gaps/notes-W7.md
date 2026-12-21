# W7 notes (Segments)

Worktree `/Users/bx.chiew/dev/work/genie-suite-cdp-v11`. Pages dir is lowercase `apps/cdp/resources/js/pages/Segments/`.

## Where things are

- Facts: `app/Segments/Fact.php` (enum, `operators()`, `window()`), `Operator.php`, `Condition.php` (`anyOf()` validates values per fact), `SegmentFacts.php` (`predicate()` match, `anyValue()`, `tally()` gives `anyChannel`), `DayPart.php` (breakfast..supper).
- Builder props: `SegmentsController::builder()` (choices: outlets, channels, orderTypes + stages, consentChannels, tiers).
- Front: `resources/js/segments.ts` (factGroups, factLabel, operatorLabel, valueKind, options, valueText, conditionText, conditionTokens), `components/segments/ConditionEditor.vue`, `types/cdp.ts` ~524 (FactKey, OperatorKey, SegmentChoices).
- Segment page: `pages/Segments/Show.vue` (⋯ menu in RecordHead #actions, `membersCaption`), controller `show()`.
- All Segments: `pages/Segments/Index.vue` (`columns`, `DEFAULTS`), TagChip `components/page/TagChip.vue`.
- Tests: `tests/Feature/Segments/SegmentFactsTest.php` (helpers `member()`, `visited()`, `matching()`), `RulesTest.php`, `SegmentsTest.php`, `SegmentPageTest.php`; UI `tests/ui/specs/segment-page.spec.ts`, `parity.spec.ts:555` (All Segments column order vs prototype).

## Decisions

- SG-8: fact `main_day_part`, label "Preferred Day Part" (the Member pages' and All Members' name for the same warehouse column; the glossary avoids "daypart"); values our `DayPart` (Breakfast, Lunch, Tea, Dinner, Supper), not v1.1's Evening / Late night (segments.md Notes). Operators: `in` "is any of" and a new `not_in` "is none of" (v1.1: is / is not, one value; ours many, as every value fact). A Member with no Preferred Day Part (no Visit in the mart's window) matches neither: "is none of" means they have one and it is not these. In "Where and how", after Main order type.
- Reopened: Archive and Restore move from the builder's bar to the Segment page's ⋯ menu beside Duplicate. The builder keeps Duplicate (a Prebuilt Segment's read-only builder says "Duplicate it"). `provisional.md` was removed (plan log, 2026-12-07), so its two rows (Archive/Restore only over the builder; Use in a Campaign without the Segment) have nothing to update; the menu items get a `deviations.md` row (v1.1's menu holds only Duplicate).
- SG-4: members tab reads `tally()` (one query: members + anyChannel) instead of `count()`.

## Built (status)

- SG-8: `Fact::MainDayPart`, `Operator::NoneOf` ('not_in'), `Condition::anyOf` validates DayPart values, `SegmentFacts::anyValue` does `not in` for NoneOf, `choices.dayParts` from the controller. Front: types (FactKey, OperatorKey, SegmentChoices.dayParts), `segments.ts` (group 'where', label "Preferred Day Part", operator "is none of", options, valueText, conditionText "is not", tokens "is not"), ConditionEditor keeps values when switching any of ↔ none of.
- SG-4: controller `show()` members tab: `tally()` → `members.reachable`; Show.vue caption "(:reach can be messaged)".
- SG-1/SG-2: Index.vue Status column second, DEFAULTS starts with status; `#cell-family` TagChip.
- Reopened: Show.vue ⋯ Archive / Restore (own Segments); Edit.vue bar keeps Duplicate only; notices reworded.
- Tests: RulesTest (3 dataset rows), SegmentFactsTest (day part), SegmentPageTest (reach); UI: segment-page.spec (caption, prebuilt menu), journeys/segments.spec (build on day part, archive, restore), parity.spec All Segments columns vs v1.1 + family chip.
- Pint: `app/Customer/Orders/Http/TransactionsController.php` ordered_imports failure predates W7 (W5's commit); not touched.
- Not done (segments.md Notes, "not counted as gaps"): builder copy Title Case ("Add Condition", "Can Be Messaged"), "Segment Name" caption, search placeholder.

## After the coordinator's rule (2026-12-07: "always follow prototype unless it is a deviation")

- Label now "Usual Day Part" (v1.1 Usual daypart, glossary spelling); operators read "is" / "is not" (keys `in` / `not_in`, still several values). `not_in` also on Lifecycle Stage, Tier (no tier = lowest: `SegmentFacts::tier()`), Favourite outlet.
- Builder per v1.1: "Segment Name" (no caption; field label "Name"), "Segment Rules" + "Members match when all conditions are true." (+ our group sentence), "Add Condition", "Add a Group (Any Of)", "Search name or mobile", Matching Members caption "Sample members who meet every condition today, the most recent visit first", Summary "Can Be Messaged" / "Cannot Be Messaged", Average Lifetime Spend (new `tally()['averageSpend']`, preview JSON `averageSpend`), By-channel rows removed (+ their CSS), the builder's action bar (Duplicate) removed: Duplicate lives in the page's ⋯.
- Compare Segments names wrap (`.cmp-tbl-name`).
- Open for the coordinator: v1.1 names Dinner / Supper "Evening" / "Late night" across the prototype (192 / 79 uses); ours (glossary, `dayPartLabel`) Dinner / Supper app-wide. Not renamed in W7.
- W14's "builder Summary's Average Lifetime Spend" is done here.
- Default period (HITL 111): not touched.

## Where it stopped (coordinator's stop, 2026-12-07)

The four follow-up items:
1. Day Part rename: done, labels only.
   - Files: transactions.ts `dayPartLabel` (Evening, Late night), segments.ts ('Usual daypart'), hours.ts comment, `DayPart::label()` used by MemberListExport, the DayPart.php docblock, CONTEXT.md's Day Part entry, AllMembersTest (Evening), the OrderingHabitsTest comment, the SegmentFactsTest name, and journeys/segments.spec.ts.
   - Keys `dinner` and `supper` are unchanged, and so are our hours.
   - Left as is: the campaign builder's quiet-time dayparts (v1.1 campaigns-data.js calls them Dinner and Late) and the All Transactions CSV (it writes keys, as its other code columns do).
2. Deviations row "Segment conditions on a value" narrowed: done.
3. Pint import order in TransactionsController.php: done.
4. Checks: partly done.
   - Done and passing: Pint `--test app tests`, types, lint, and the touched Pest files run serially (272 passed). The parallel run hit "too many clients".
   - Stopped: the full `pnpm test:ui` run started after the rename. It was stopped part-way and has no result, so it needs a rerun.

Day Part hours:

| Day Part | v1.1 (data.js `behaviour.dayparts`) | Ours (dbt `cdp_day_part`) |
|---|---|---|
| Breakfast | 07:00–11:00 | 05:00–11:00 |
| Lunch | 11:30–15:00 | 11:00–15:00 |
| Tea | 15:00–17:00 | 15:00–18:00 |
| Evening (ours: Dinner) | 17:00–21:00 | 18:00–22:00 |
| Late night (ours: Supper) | 21:00–close | 22:00–05:00 |
