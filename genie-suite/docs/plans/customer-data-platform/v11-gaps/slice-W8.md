# Slice W8: the builder hand-off (slice map)

Plan: [plan.md](./plan.md), row W8. v1.1's `builder-frame.js` `BFRAME.handoff` (`tab`, `from`, `send`, `done`, `listen`): from the Campaign builder (`Pages/Campaigns/Builder.vue`) or the Automation builder (`Pages/Automations/Builder.vue`), Build a segment and New Voucher open the Segment builder (`Pages/Segments/Edit.vue`) or the Voucher builder (`Pages/Vouchers/Edit.vue` or create) in a new tab (`components/campaigns/builder/WhoStep.vue`, `OfferStep.vue`, shared by both builders). On save, the new tab shows its done card ("Segment X Saved" / "Voucher X Created", View, Close Tab) and hands the record back; the builder's tab picks it in its field once, with a toast "Segment X picked". One small module (`resources/js/handoff.ts`, BroadcastChannel or `storage` events keyed by a tab id in the URL) serves both sides.

Vouchers Reopened: a new Voucher is a Draft until activated (HITL 104's default). A Campaign cannot launch on a Draft Voucher: picking it is fine; the builder's readiness check must say it needs activating (check what PlanCheck does with a Draft today and make the message plain), or offer Activate from the done card. Record the call.

## Gap rows

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-13 | Build a segment and New Voucher say they open a new tab: hover tip "Opens the segment/voucher builder in a new tab. Your campaign (automation) stays open here." and `aria-label` "… (opens in a new tab)" (deck slide 8). Ours has `target=_blank` and the icon only | `campaign-builder.html` 26–28, 437, 456 | `WhoStep.vue` 41, `OfferStep.vue` 64 | UI only | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-14 | Picked on return: what the new tab saves comes back once and is **picked** in its field, with a toast "Segment {name} picked" / "Voucher {name} picked", and the builder reads Not saved yet. Ours only reloads the lists on focus, so staff must find and pick it | `campaign-builder.html` 951–958, `builder-frame.js` 179–216 (`handoff.listen`) | `Builder.vue` 196–203 | UI only plus a hand-off (the link carries `from`, `field`, `tab`; the other builder posts the new id back) | M |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-15 | The new tab's done card: the Segment or Voucher builder opened from a campaign shows, after saving, "Segment {name} Saved" / "Voucher {name} Created", "It is picked in your campaign. You can close this tab.", **View Segment** / **View Voucher** and **Close Tab**, in place of moving on | `builder-frame.js` 197–203; `builder.html` 139, `voucher-builder.html` 603 | none (links are `/segments/create`, `/vouchers/create` with no `from`) | UI only (on the Segment and Voucher builders) | M |

segments.md · ## Segment builder (`builder.html` + `builder-frame.js` → `Pages/Segments/Edit.vue`, /segments/create and /segments/{id}/edit)
| SG-7 | A builder opened from a Campaign in a new tab (`?from=campaign&tab=<id>`) does not move on after Save. It shows a done card: "Segment X Saved", "It is picked in your campaign. You can close this tab.", then View Segment and Close Tab. It also hands the new Segment back to the opening tab once, through localStorage `cdp.handoff`. Ours always goes to the Segment page, and the Campaign tab only reloads its list on focus. The pick, the toast and "Not saved yet" on the Campaign side belong to the Campaigns area. | `builder.html:137–139`; `builder-frame.js:179–220` (`handoff.send`, `done`); `campaign-builder.html:22, 951` (`listen`) | `Edit.vue:77–83`; `SegmentsController.php:113–118` (redirects to show); `WhoStep.vue:41` (plain `/segments/create` link); `Builder.vue:197–203` (`reread` on focus) | UI only (a query flag and a client hand-off; the controller's redirect stays) | M |

- **K5's call, "New Voucher opens in a new tab, and the new record is in the list on return"** (campaigns-v1.1.md:104; `components/campaigns/builder/OfferStep.vue:12-13`). In v1.1, the builder opened from a Campaign hands the new Voucher back to the Campaign's tab, which picks it. The builder's own tab says "Voucher X Created" with View Voucher (voucher-builder.html:602-603; deck p.08 and open question 13). Under HITL 104 a new Voucher is a Draft, so picking it also needs it activated, or the Campaign to accept a Draft. This is shared with the Campaigns area.

## Tests

- A journey (`specs/journeys/campaigns.spec.ts` or a new `handoff.spec.ts`): from the Campaign builder open Build a segment, save in the new tab, see the done card, return, the Segment is picked with its toast; the same for New Voucher and from the Automation builder.
- `specs/journeys/leave.spec.ts` must still pass (the builder's Leave Without Saving? must not fire on the hand-off).
