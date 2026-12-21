# Slice W10: Loyalty's figure pages (slice map)

Plan: [plan.md](./plan.md), row W10. Seven new measure pages under Loyalty Performance (`Pages/Loyalty/Analytics.vue`), on W2's measure kit, following the pattern of `ReferralPerformanceController` and `Pages/Referrals/Measure.vue` (or Vouchers' `Measure.vue`): Points Issued, Points Used, Points Outstanding, Points Expired, Redemption Rate, Redeeming Members, Estimated Liability. Routes `/loyalty/performance/{measure}`; the sidebar lights Loyalty Performance on them (as Campaign Performance's figure pages). The KPI cards link to them (LR-1). `rewards-tiers.html` and `rewards-cash.html` are not built (v1.1 orphans them). HITL 34's parking under HITL 3 no longer holds (all of HITL 3's groups are built): record in `../hitl-details.md` that W10 builds them.

Points Used's Reward Types split (points to cash vs points to voucher) needs `point_entries.member_voucher_id` in the warehouse: load it in the data pipeline (`data-pipeline/cdp/source.py` and the staging model) and say so in the log; the dev and UI warehouses get it from `tests/ui/database.php` / the seeders.

## Gap rows

loyalty-referrals-content.md · ## Loyalty Performance (`rewards.html` → `js/pages/Loyalty/Analytics.vue`, /loyalty/analytics)
| LR-1 | None of the five KPI cards (Points Issued, Used, Expired, Outstanding, Estimated Liability) opens its figure page. `KpiCard` already takes `href`. | P/rewards.html:46,51,56,63,68 | js/pages/Loyalty/Analytics.vue:208; js/components/page/KpiCard.vue:29 | UI only (once LR-3 to LR-7 exist) | S |

loyalty-referrals-content.md · ## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)
| LR-3 | **Points Issued** page. A trend comparing against Points Used, with breakdowns by Order Channel and by Tier. This first page also carries the shared base: a route, a controller action and a measure page on the measure kit. | P/points-issued.html:16-20 | none (routes/web.php:168 has only /loyalty/analytics) | existing data: `cdp_points_daily.points_earned`; tiers as `Loyalty::tierPoints`; Order Channel needs a mart join from `stg_cdp__point_entries.pos_order_id` to the order's channel | M |

loyalty-referrals-content.md · ## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)
| LR-4 | **Points Used** page. A trend comparing against Points Issued and Points Expired. Its Reward Types breakdown (Mobile App only) splits Points to cash from Points to voucher; the voucher row opens Points-to-voucher. The cash row opens the **Cash Uses drawer**: Discount Given, Points Spent, Uses, Conversion, By Order Channel, and Recent Uses (10 Members, with date, channel and points). It also has a Tiers breakdown. | P/points-used.html:17-37 | none | existing data, not in the warehouse: `point_entries.member_voucher_id` separates a Reward from points-to-cash, but dlt does not load it (data-pipeline/cdp/source.py:170-180). Recent Uses names Members (personal data). | L |

loyalty-referrals-content.md · ## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)
| LR-5 | **Points Expired** page. The trend is inverted, Used and Issued are compared on the left scale, and it has a Tiers breakdown. | P/points-expired.html:17-20 | none | existing data: `cdp_points_daily.points_expired` and `cdp_member_points_daily` | S |

loyalty-referrals-content.md · ## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)
| LR-6 | **Points Outstanding** page. A stock trend comparing against Issued and Used, with Tiers taken from the current holders. | P/points-outstanding.html:16-20 | none | existing data: `cdp_points_daily.points_outstanding`; holders by tier as `Loyalty::tiers` | S |

loyalty-referrals-content.md · ## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)
| LR-7 | **Estimated Liability** page. Outstanding points valued in money, inverted, with Tiers by liability. | P/estimated-liability.html:16-18 | none | existing data: `Loyalty::worth` over LR-6's series | S |

loyalty-referrals-content.md · ## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)
| LR-8 | **Redemption Rate** page. Used ÷ issued, with a Tiers breakdown weighted by Points Issued. Only the top-bar search's SUBPAGES links to it. | P/redemption-rate.html:16-19; P/shell.js:3223 | none | existing data: `cdp_points_daily` | S |

loyalty-referrals-content.md · ## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)
| LR-9 | **Redeeming Members** page. Distinct Members who spent points, comparing against Points Used, with Tiers. Only SUBPAGES links to it. | P/redeeming-members.html:17-20; P/shell.js:3222 | none | existing data: `cdp_member_points_daily.points_redeemed > 0` | S |


## Tests

Pest for the reader(s) (by period, compare, breakdowns, against hand-worked figures); dbt tests for a new column; `pages.ts` gets the seven pages; `screens.spec.ts` only if a baseline is wanted.
