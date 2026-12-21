# W19: one set of compare cases for the PHP and the TypeScript

Source: the user, 2026-12-09, on whether the browser keeps its own copy of the compare math: "not sure, as long as its behavior is consistent across cdp & dashboard". Both apps already share each side: the server uses `packages/genie-period` and the browser uses `@genie/ui/lib/period`. The risk is the two copies drifting apart. If they do, the picker shows one compare range and the figures use another.

## Goal

One JSON file of cases that both the PHP and the TypeScript test suites run. Each case is an input with the range and words it must give. A change to either side that breaks a case fails that side's tests.

## Where

- PHP: `packages/genie-period/src/{PeriodToken,Compare,CompareMode,CompareAlign,Day}.php`, with its Pest suite in `packages/genie-period/tests/`.
- TS: `packages/ui/src/lib/period/compare-filter.ts` and `period-token.ts`, with its Vitest in `packages/ui` (`compare-filter.test.ts`, `period-token.test.ts`; `packages/ui/vitest.config.ts`, Node environment).
- Fixture: `packages/genie-period/tests/fixtures/compare-cases.json`. The PHP package owns the rules. The TS test reads the file by a relative path from the repo, the way `packages/ui` already reaches sibling packages.

## Cases (at least)

- Rolling 7, 28 and 91 days, with Previous Period by Day of Week and by Date: `previousDays` (weekday shift `ceil(days/7)*7`, or `days` by Date).
- Rolling with Previous Year.
- Tokens: a month, a month to date, a year to date, a custom range. Each with Previous Period (the to-date rule) and Previous Year, by Date and by Day of Week.
- Edge days: 29 February, 1 January, a month's last day, and a range across a year end.
- Defaults: `defaultAlign`, `previousIsYear` and the modes offered for each period.

Take each expected value from what the PHP gives today. If PHP and TS disagree on a case, stop and report it before changing either side, with the inputs and both outputs.

## Runs

- `packages/genie-period`'s Pest suite (`vendor/bin/pest` in that package).
- `packages/ui` `pnpm test` and lint.
- `apps/cdp` and `apps/dashboard` `pnpm types:check`.
- No UI run is needed: no app code changes.
