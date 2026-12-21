# Slice W7: Segments (slice map)

Plan: [plan.md](./plan.md), row W7. Pages: `Pages/Segments/*` (Show, Index, Edit = the builder, Compare = Segment Performance). F3 built the Segment page's v1.1 header, Used In and fixes (`../campaigns-v1.1.md` log): do not redo them. W1 gave the tables their sort and the "Yes" chips.

## What to build

The rows below, plus the **Usual daypart** condition (SG-8): `cdp_member_profile.main_day_part` exists in the warehouse; make it a segment fact the builder offers (is / is not Breakfast, Lunch, Tea, Evening, Late night), as the existing facts are added (find how a condition reaches the rule engine and the Member count). Segments Reopened: Archive and Restore in the Segment page's ⋯ menu beside Duplicate (v1.1 has the menu; `provisional.md`'s builder row records the old call: update it). `provisional.md`'s row saying Use in a Campaign does not carry the Segment is out of date since F3: fix the row.

## Gap rows

segments.md · ## All Segments (`all-segments.html` → `Pages/Segments/Index.vue`, /segments/library)
| SG-1 | v1.1 moves Status to the second column, straight after Segment. Ours puts it last of the defaults. | `all-segments.html:23` | `Index.vue:78–87`, `DEFAULTS` 95 | UI only | S |

segments.md · ## All Segments (`all-segments.html` → `Pages/Segments/Index.vue`, /segments/library)
| SG-2 | Family shows as a quiet tag chip (`tagChip`). Ours is plain text. | `all-segments.html:25`; `shell.js:4051` | `Index.vue:62–71` (no `cell-family` slot) | UI only | S |

segments.md · ## The Segment page (`segment.html` → `Pages/Segments/Show.vue`, /segments/{id})
| SG-4 | The Members tab's caption also says how many can be messaged: "Showing 50 of N … matching the rule (R can be messaged), as at …". Ours leaves out the reach. | `segment.html:121–124` | `Show.vue:275–289` | existing data: `SegmentFacts::tally()` `anyChannel` (the builder's preview already reads it, `SegmentsController.php:258–275`) | S |

segments.md · ## Segment builder (`builder.html` + `builder-frame.js` → `Pages/Segments/Edit.vue`, /segments/create and /segments/{id}/edit)
| SG-8 | New condition: **Usual daypart** is / is not Breakfast, Lunch, Tea, Evening, Late night. It backs v1.1's audience Segments "Orders at Tea", "Orders at Breakfast". Ours has no day-part fact. | `seg-model.js:49, 79, 84` | none (`app/Segments/Fact.php:13–43`; `ConditionEditor.vue`) | existing data: `cdp_member_profile.main_day_part` (dbt `marts/cdp_member_profile.sql:36,112`; read already by `MemberRecord.php:86`), labels from `DayPart` (breakfast, lunch, tea, dinner, supper) | M |

## Reopened

- **Archive and Restore only over the builder** (`provisional.md`, The builder and the form kit, the "Duplicate, Archive, Restore" row). The reason given was "the Segment page has no place for them". v1.1's Segment page now has a ⋯ More actions menu (`segment.html:62–63`; ours `Show.vue:305–312`), so that place exists. v1.1's menu holds only Duplicate, so moving Archive and Restore into it is our call, not the prototype's.

## Tests

- Pest for the new fact (rule evaluation and count); `specs/segment-page.spec.ts`; the sweeps for the Segment pages.
