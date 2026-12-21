# Slice W6: Members' reach and data (slice map)

Plan: [plan.md](./plan.md), row W6. Rows that need data the pages do not get yet. Data lives in three places: the CDP database (Laravel, `app/`), the Customer API's database (`app/Customer/`, connection `customer`), and the warehouse marts built by dbt (`data-pipeline/`, read through the CDP's warehouse readers). ADR-025's arch test (`tests/Arch/CustomerApiTest.php`) limits which CDP modules may use `App\Customer`: read it before adding a read.

## What to build

1. **The Reachable drawer** (MB-2) on All Members' Reachable tab, from consent counts and the per-Campaign channel figures that exist.
2. **The Reachable Members page** (MB-25): a measure page (W2's kit) on a daily count of reachable Members, overall and by broadcast channel. Nothing records the count per day: add a daily snapshot (a dbt mart from consent history if the warehouse holds consent changes with dates; otherwise a nightly job writing a small table) and say in notes which and why. HITL 102 (open) asks whether Members Messaged's Compare with offers Reachable Members: build the page; do not add it to Members Messaged's Compare with until HITL 102 is answered.
3. **Preferred Day Part, Preferred Payment, Addresses count** as All Members' columns (MB-5) and Preferred Payment on the Member page (MB-13): `cdp_member_profile.main_day_part` exists; payment needs a `main_payment` beside it in the mart (from order payments).
4. **Replace Mobile Number** (MB-20): v1.1's dialog, OTP to the new number, the number changes only when the Member confirms. Find the existing OTP (`OTP_TEST_PHONES` in `tests/ui/server.ts`, Add Member's flow) and reuse it.
5. **All Members' Referrals and Referred By columns** (members Reopened; HITL 5's reason no longer holds: referrals are built), with Referred By's tip from `terms.ts` (MB-3's leftover from W1) and its text filter.

## Gap rows

members.md · ## All Members (`members.html` → `Pages/Members/Index.vue`, /members)
| MB-2 | The Reachable tab is missing its **Who can get each broadcast channel** link, which opens the **Reachable Members** drawer. The drawer holds: a link to *Reachable members over time* (MB-25); **Who you can reach** (a stacked bar and rows by channel combination, then the Reachable total); **Who you can't reach** (No marketing consent, Do Not Direct Market, each a count, a %, and a link that filters the list); **How each broadcast channel performs** in the period (Reachable, Messages, Ordered After, Opt-Outs, Cost / Message, Cost / Order, plus a footnote); and a **Show Reachable Members** button | `members.html:435, 441-468` | none | Existing data: counts by consent channel and DND from `MemberList`/`member_consents`. Per-channel performance is in the Campaign sends: aggregate what `CampaignChannelRow` (`components/campaigns/performance/MessagingChannels.vue`) holds per Campaign over the period. SMS and push only (no WhatsApp: `provisional.md` Can Be Messaged On) | L |

members.md · ## All Members (`members.html` → `Pages/Members/Index.vue`, /members)
| MB-5 | Edit Columns lacks **Preferred Day Part**, **Preferred Payment** and **Addresses** (count) | `members.html:104-111` | none (`Members/Index.vue:184-186` has Outlet, Order Channel and Order Type only) | Day Part and Addresses: existing data (`cdp_member_profile.main_day_part`, which Show already gets as `preferences.mainDayPart`; the `member_addresses` count). Payment: new data, a `main_payment` column in `cdp_member_profile.sql` from the orders' payments | M |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-13 | Preferences lacks **Preferred Payment** | `member.html:345` | `Members/Show.vue:212-222` | New data: a `main_payment` column in `cdp_member_profile.sql` (as MB-5) | M |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-20 | ⋯ ▸ Replace Mobile Number is a dialog: New Mobile Number, then a guard list ("An OTP goes to the new number. The number changes only when the member confirms the code…"), and **Send OTP**. Ours opens Edit Details at `#phone` and changes the number on save, with no OTP | `member.html:75-80, 116-124` | `Members/Show.vue:290-292`; `Members/Edit.vue:51-61` | New backend: an OTP to the new number and a confirm step before `members.update`. It can follow `AddMemberController` start/confirm | M |

members.md · ## Reachable Members (`reachable-members.html` → no app page)
| MB-25 | This page is missing (it opens from MB-2's drawer, "Reachable members over time"). It is a measure page with Back to All Members. It shows the **Reachable Members Trend** (the figure, its change against the previous period, a trend line), with Compare with **Total Members** on the left scale. Then the **Reachable Members Breakdown**, one tab, *Broadcast Channels*: Broadcast Channel, Reachable Members (with a bar), Share of Reachable and Change, for SMS, WhatsApp and App push (a member can be on several) | `reachable-members.html:8-18`; capture `shots/reachable-members.proto.png` | none | New data: a daily count of reachable members, overall and by channel. The warehouse keeps only today's consent: the same lack as HITL 102 (`hitl.md:55`). In the CDP the channels are SMS and push only | L |

## Reopened

- **All Members' Referrals column** (`provisional.md:28`, HITL 5: "the Member list holds no referral counts"). Referrals are built now (D5: `referrals` table, All Referrals). So the v1.0/v1.1 default **Referrals** column (`members.html:79`) and the **Referred By** column (`members.html:82`, a text filter) have data, and the premise of the decision no longer holds.
- **Adjust Points' reason** (`provisional.md:42`: a typed reason, where the prototype has a list). v1.1 replaced the native select with the kit's dropdown, with the same four reasons (`member.html:69-73`). The control changed, but the list did not, so the decision can stand unless the list is wanted.

## Tests

- Pest for each new reader, the snapshot and the OTP flow; dbt tests on a new mart column (`data-pipeline/`, see its AGENTS.md); `tests/ui/database.php` builds the marts for the UI tests: extend it for a new mart or column.
- `tests/ui/pages.ts`: add Reachable Members. A journey for Replace Mobile Number (`specs/journeys/members.spec.ts`).
