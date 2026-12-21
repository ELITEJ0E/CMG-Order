# Slice W9: Vouchers (slice map)

Plan: [plan.md](./plan.md), row W9. Pages: `Pages/Vouchers/*` (Performance, Measure, Index, Edit = builder and Edit Terms, Show, Settings). F5–F8 built much of v1.1's Vouchers (`../campaigns-v1.1.md` log, `../followon-inventory.md`): do not redo them. W1 gave list tips and chips, W2 the measure kit's rules (VC-2 done), W4 the save bar naming its record (VC-16 done). Promo codes (VC-15) are not built (HITL 108).

## What to build

The rows below, and vouchers Reopened's HITL 53 items: v1.1 counts **users** for Repeat Orders on the Voucher page while Voucher Performance counts uses (HITL 53 answered "because it is Voucher used"): keep the user's answer, and record that v1.1 differs, unless the row shows the user's answer covered only Voucher Performance; v1.1 drops the KPI basis lines (VC-1): follow v1.1. **Delete Draft** (VC-14) needs a delete route: only a Draft never issued, its Change Log entry as other deletes.

## Gap rows

vouchers.md · ## Voucher Performance (`voucher-performance.html` → `js/pages/Vouchers/Performance.vue`, /vouchers/performance)
| VC-1 | The four KPI cards still show basis lines ("0.0% use rate, 244 issued", "% of voucher order sales", "per voucher order", "net sales on voucher orders"). v1.1 removes every basis line ("Ivy, 28 Nov; C82, rule 51"). | voucher-performance.html:61 (`kpiCard` gets no `basis`) | Performance.vue:73-100 (`sub`) | UI only | S |

vouchers.md · ## Voucher Performance (`voucher-performance.html` → `js/pages/Vouchers/Performance.vue`, /vouchers/performance)
| VC-3 | Voucher ROI includes the sales of Vouchers that cost no discount (a bonus-points Voucher). v1.1 counts only the order sales of Vouchers that cost a discount (`salesD`). This affects the ROI card, the scatter's "All vouchers: RM x Voucher ROI" line, and the Voucher ROI page. | voucher-performance.html:37-38; voucher-model.js:75-78; voucher-roi.html:18-19 | `app/Customer/Vouchers/VoucherPerformance.php:264-270` (`totals`: all sales) | existing data (filter the uses to Vouchers with a discount) | S |

vouchers.md · ## Voucher Performance (`voucher-performance.html` → `js/pages/Vouchers/Performance.vue`, /vouchers/performance)
| VC-4 | In New and Won Back Members, the ranking's third column reads "Share of Users" (count ÷ users). v1.1 changed it to **Share of Uses** (count ÷ the Voucher's uses), since the groups count uses. | voucher-performance.html:146-148 | Performance.vue:210, 342 | UI only (`row.used` is on the row) | S |

vouchers.md · ## Voucher Performance's figure pages (`vouchers-used` / `discount-given` / `voucher-order-sales` / `voucher-roi` .html → `js/pages/Vouchers/Measure.vue`, /vouchers/performance/<same>)
| VC-5 | Vouchers Used: Compare with offers only Vouchers Issued. v1.1 adds **Use Rate**. | voucher-trends.js:27 | Measure.vue:83-90 | existing data (a per-point use-rate series from the issued rows, which `overviewSeries` lacks) | S |

vouchers.md · ## Voucher Performance's figure pages (`vouchers-used` / `discount-given` / `voucher-order-sales` / `voucher-roi` .html → `js/pages/Vouchers/Measure.vue`, /vouchers/performance/<same>)
| VC-6 | Discount Given has no Compare with. v1.1 adds **Voucher Order Sales** and **Vouchers Used**. | voucher-trends.js:28 | Measure.vue:91 (`compares: []`) | UI only (both series are sent) | S |

vouchers.md · ## Voucher Performance's figure pages (`vouchers-used` / `discount-given` / `voucher-order-sales` / `voucher-roi` .html → `js/pages/Vouchers/Measure.vue`, /vouchers/performance/<same>)
| VC-7 | Voucher Order Sales: Compare with offers only Discount Given. v1.1 adds **Vouchers Used**. | voucher-trends.js:29 | Measure.vue:92-99 | UI only | S |

vouchers.md · ## Voucher Performance's figure pages (`vouchers-used` / `discount-given` / `voucher-order-sales` / `voucher-roi` .html → `js/pages/Vouchers/Measure.vue`, /vouchers/performance/<same>)
| VC-8 | Voucher ROI has no Compare with. v1.1 adds **Discount Given** and **Use Rate**. Its ROI also takes VC-3's rule. | voucher-roi.html:33-35 | Measure.vue:100-107 (`compares: []`) | existing data (the use-rate series of VC-5) | S |

vouchers.md · ## All Vouchers (`vouchers.html` → `js/pages/Vouchers/Index.vue`, /vouchers)
| VC-9 | The list opens sorted by **Status** in v1.1's stage order (Running, Scheduled, Paused, Ready, Draft, Ended). v1.1 changed this from Used. Ours opens on Valid From, newest first. | vouchers.html:36 (`sort:{k:'status', dir:1}`) | Index.vue:122 | UI only | S |

vouchers.md · ## All Vouchers (`vouchers.html` → `js/pages/Vouchers/Index.vue`, /vouchers)
| VC-10 | v1.1 draws the Type cell as a tag chip. Ours shows plain text. | voucher-model.js:147 (`tagChip(x.type)`) | Index.vue:57-66 (no `#cell-type` slot) | UI only | S |

vouchers.md · ## Voucher (`voucher.html` → `js/pages/Vouchers/Show.vue`, /vouchers/{id})
| VC-11 | Paused Voucher: v1.1 adds a banner card on Performance (pause icon, "**Issuing paused.** No new copies are being issued; members who already hold this voucher can still redeem it until expiry.") with a **Resume** button. Ours has a plain one-line note above the tabs, shown on every tab, with no Resume. | voucher.html:207-209, 217 | Show.vue:488 | UI only | S |

vouchers.md · ## Voucher (`voucher.html` → `js/pages/Vouchers/Show.vue`, /vouchers/{id})
| VC-12 | Profile for a Voucher a Reward gives (v1.1's "Claim with points") lacks three rows: **Redeemed In** (a link to Points-to-voucher with "N points"), **Redemptions** and **Points Spent**. Ours shows the same five rows for every Voucher. | voucher.html:193 | Show.vue:597-620; `VoucherProfile` in `js/types/cdp.ts:725` | existing data (the Reward and its price; Points Spent from the ledger, as `RewardsController::withCounts` at :127) | M |

vouchers.md · ## Voucher (`voucher.html` → `js/pages/Vouchers/Show.vue`, /vouchers/{id})
| VC-13 | In the Terms tab, Distribution rows are plain names. v1.1 links each Campaign or Automation to its page, and links the points row to Points-to-voucher with "Points-to-voucher, N points". | voucher.html:231-232 | Show.vue:648-662; `VouchersController::distribution()` :291-307 (source and name only) | existing data (carrier ids; the Reward's id and price) | S |

vouchers.md · ## Voucher (`voucher.html` → `js/pages/Vouchers/Show.vue`, /vouchers/{id})
| VC-14 | A Draft that was never issued cannot be deleted. v1.1's draft page has **Delete Draft** (confirm "Delete This Draft? This cannot be undone.") and **Continue Editing** in its header. Ours offers Activate, plus Edit, Duplicate and End Voucher under More. All Campaigns' drafts already have Delete Draft (K6c-1). | voucher-draft.html:29-37, 52 | Show.vue:418-445 | new data (a delete route for a never-issued draft, with a Change Log row) | M |

vouchers.md · ## Voucher builder (`voucher-builder.html` → `js/pages/Vouchers/Edit.vue`, /vouchers/create)
| VC-17 | The step's title still carries its number ("1. What kind of offer is it?") and the first and last steps keep a caption. v1.1 drops both, since the stepper and the footer already number the step ("27 Nov"). | voucher-builder.html:521-522 | Edit.vue:294-299, 526-527 | UI only | S |

vouchers.md · ## Voucher builder (`voucher-builder.html` → `js/pages/Vouchers/Edit.vue`, /vouchers/create)
| VC-18 | When nothing is missing, Review has no confirmation. v1.1 adds a check line above the rows: "**Ready to create.** Everything required is set." | voucher-builder.html:322 | Edit.vue:760-775 | UI only | S |

## Reopened

- **HITL 53, Repeat Orders counts uses** (the user, 2026-11-25: "because it is Voucher used", applied to each Voucher's page too). v1.1 now counts **users** on the Voucher's page: "Its users who ordered again with no voucher", in the Users column (voucher.html:170-173, from `F.used` in v1.0 to `F.users`). Voucher Performance still weights by uses. Ours counts uses on both (Show.vue:554-556).
- **HITL 53, "the KPI card's basis line sits under the figure"**. v1.1 removes the basis lines altogether (VC-1).


## Tests

The UI seed (`apps/cdp/tests/ui/database.php`) has no Voucher use, so Voucher Performance's figure pages and Referral Vouchers Used draw empty trends with no Compare with (W2's verifier could not exercise them): seed used Voucher copies across the last year so these pages have figures, and check Compare with on them. Pest for Delete Draft and any reader changed (`VoucherPerformance`); `specs/journeys/vouchers.spec.ts`; the sweeps for every Voucher page in `pages.ts`.
