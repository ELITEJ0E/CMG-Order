# Slice W2: the measure kit (slice map)

Plan: [plan.md](./plan.md), row W2. The figure ("measure") pages share one kit: `apps/cdp/resources/js/components/measure/` (`MeasureTrendCard.vue`, `MeasureBreakdownCard.vue`, `CompareToggles.vue`), the chart `TrendChart.vue` and its helpers `@/trend` (`resources/js/trend.ts`), `components/page/KpiCard.vue`, and the period bar `components/analytics/PeriodPicker.vue`. The prototype's kit is in `shell.js` (compare, `trendPage`, `pbar`) and `cards-*.js`.

## What to build

1. **Compare with** (SH-7, OR-15): every figure tickable (no cap of four), v1.1's 8 compare colours (through theme tokens: add app tokens if the theme has none, never edit `*.tokens.json`/`*.tokens.css`), a series on its own axis labelled "(own scale)" in the chart's key. Every figure page uses the kit: Member Trends', Contribution's, Habits', Voucher Performance's, Referral Performance's and Campaign Performance's.
2. **No change against nothing** (VC-2): a KPI card or a measure head whose previous figure is missing or zero shows no change pill and no "vs prev" line (v1.1 `cards-campaigns.js` `can`, and the voucher pages). One rule in `KpiCard.vue` and `MeasureTrendCard.vue`'s head.
3. **The period bar pinned** under the top bar as the page scrolls (SH-4), and the period and compare pills without hover text, the date range in the pill's menu instead (SH-6).

## Gap rows

orders.md · ## Member Orders, Orders per Member, Median Visit Cadence, Repeat Rate (`member-orders` / `orders-per-member` / `visit-cadence` / `repeat-rate.html` → `ContributionMeasure.vue` (member-orders), `HabitsMeasure.vue`, /orders/habits/<same>)
| OR-15 | Trend key: a ticked line in a unit other than the right axis's says **(own scale)** in the key, new in v1.1. Ours gives the third unit its own scale but names it bare in the key. On Member Sales, tick Member Orders and Member AOV to see it. | shell.js:5040-5044 (`m.own`, the key's "(own scale)") | components/charts/TrendChart.vue:264-267 (`keyLabel`: right only) | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-4 | Filter bar (period and compare pills) pinned under the top bar as the page scrolls. | `shell.js:5449`, `5573` (`pbar`) | `components/analytics/PeriodPicker.vue:34`; `css/components.css:1625` (`.filter-bar`), `1764` (`.page-bar`), neither sticky | UI only | M |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-6 | The period and compare pills lose their hover text (the date range moves into the pill's menu). | `shell.js:2758`, `2763` | `components/analytics/PeriodPicker.vue:41`, `52` (`:title`) | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-7 | **Compare with.** Every figure can be ticked (no cap of four), 8 compare colours, and a series on its own axis is labelled "(own scale)". Ours disables boxes past the cap, has 4 colours and labels "(right scale)". | `shell.js:4725` (`COMPARE_COLORS`), `4892`, `~5006` (`capTicks(){}` emptied), `5044` | `components/measure/CompareToggles.vue` (`full`); `trend.ts:132`; `components/charts/TrendChart.vue:266`; cap applied in `Pages/Lifecycle/Measure.vue:290`, `Orders/ContributionMeasure.vue:161`, `Orders/HabitsMeasure.vue:198`, `Referrals/Measure.vue:197`, `Vouchers/Measure.vue:272`, `Campaigns/Measure.vue:346` | UI only | M |

vouchers.md · ## Voucher Performance (`voucher-performance.html` → `js/pages/Vouchers/Performance.vue`, /vouchers/performance)
| VC-2 | When the period before has no figure, a card still reads "vs prev N days". v1.1 shows neither the pill nor the comparison line ("no change against nothing", as on Campaign Performance). | voucher-performance.html:56-58, 61-62 | Performance.vue:104 (`against` is set whenever `before` is not null) | UI only | S |

## Tests to extend

- `apps/cdp/tests/ui/specs/screens.spec.ts` holds chart baselines: an intended change needs `--update-snapshots`, and look at the new PNGs.
- A spec for Compare with (tick five figures on one measure page; the own-scale key) and for the pinned bar, in a new `specs/measure.spec.ts` or `member-trends.spec.ts`.
- `pnpm types:check`, `pnpm lint:check`; the sweeps for the measure pages.
