# K8b: the builder's automation mode, prototype inventory

From CDP Prototype v1.1 `campaign-builder.html` (automation mode, `B.auto`), `campaigns-data.js` (TRIGGERS, TRIG_AUD,
GOAL_AUTO) and `campaign-page.js` (Make It Automatic). Built in slice K8b of [campaigns-v1.1.md](./campaigns-v1.1.md).

## How it opens

| Prototype | Ours | What |
|---|---|---|
| `campaign-builder.html?auto=new` | `/automations/build` | New Automation, no trigger picked |
| `?auto=new&trigger=k` | `/automations/build?trigger=k` | Set Up from a Not Set Up card or the Goal picker's cover bar; ignored when `k` is taken |
| `?editauto=k` | `/automations/{id}/build` | Edit: the Automation as saved, at Review, every step done |
| `?copy=CODE&auto=1` | `/automations/build?from={campaignId}` | Make It Automatic: Lapsed member (edit it if set up, else new), the Campaign's voucher, channels, template, SMS and push carried, at Review |

Title "New Automation" or "Edit Automation"; back link "Back to All Automations" or "Back to {name}".

## The bar

- Cancel only (no Save as Draft, no save state): to `/automations` or the Automation's page.
- Leave Without Saving? through the shared guard.

## Steps

Trigger, Who, Offer, Message, Review. A step with nothing missing shows done before it is opened once a trigger is
picked; Review only once opened.

### 1. Trigger: "What Starts It?"

- Edit notice (edit only): "**Editing {name}.** Changes apply to the next member it sends to. Messages already sent stay as they were."
- **Trigger**
  - New: option cards, two across, of the triggers with no Automation yet, in BD's order: Welcome new member, Profile
    completed, After first order, Birthday, Points expiring, Almost at the next tier, Reached a new tier, Lapsed member.
    Each card: name and description. Hint: "One automation per trigger prevents duplicate messages to the same member."
  - None free: info notice "Every trigger has an automation. All Automations" (link).
  - Edit: a locked value (lock icon) with the trigger's name; the description as the section caption.
  - Picking a trigger fills its default timing, voucher, template, channels and name (unless the name was typed), as
    a goal fills a Campaign.
- Below shown only once a trigger is picked:
- **Automation Name**: text input.
- **When It Sends**: caption "Timed from when the trigger happens. Nothing goes out between {quietFrom} and {quietTo}."
  - Presets with Custom (the kit's preset-number control), per trigger:
    - welcome: Right Away · 1 Day · 3 Days · Custom (days after joining)
    - first order: 1 Day · 3 Days · 7 Days · Custom (days after their first order)
    - tier up: Right Away · 1 Day · Custom (days after)
    - birthday: 1st of the Month · 7 Days Before · On the Day · Custom (days before the birthday)
    - points expiring: 14 Days · 7 Days · 3 Days · Custom (days before they expire)
    - near tier: 10% · 20% · Custom ("When within" … "% of the next tier")
    - lapsed: Right Away · Custom (days after they become Lapsing)
    - profile completed: no control; the text "Right away."
  - Custom: 1 to 60 days, or 5 to 50 %; starts at 5 (days) or 15 (%).
  - Hint under it: "Sends {timing sentence, lower case first letter}."
- **Send At** (only for a timing in days: days after/before, 1st of the month, on the day):
  - Segments: "When Quiet Hours End" (birthday, points expiring) or "Same Time as the Trigger" (the rest); "A Set Time".
  - A Set Time: a dropdown of half-hours 09:00 to 20:30, placeholder "Choose a time", clock icon.
  - Hint: "Sent at the same time for every member." / "Sends at {quietTo} on the trigger date." / "Sends at the trigger time, or {quietTo} if during quiet hours."
- **Once per Member**: caption "Prevents duplicate sends to the same member."; a locked value with the trigger's once text.
- Errors: "Choose what starts it." · "Add an automation name." · "Enter a number from {min} to {max}." · "Choose when it sends." · "Choose a time."

### 2. Who: "Who Gets It?"

- **Members**: caption "Every member this happens to, who agreed to marketing."; a locked value (users icon) with the
  trigger's audience (TRIG_AUD) and the hint "About {n} a month".
  - Audiences: Everyone who joins · Members who complete their profile · Members after their first order · Members
    with a birthday that month · Members with points expiring · Members close to the next tier · Members who reach a
    new tier · Members who just became Lapsing.
- **Preferred Outlet**: the Campaign builder's section (All Outlets / Choose Outlets).

### 3. Offer: "What Are You Offering?"

- The Campaign builder's Voucher section, caption "It lands in members' wallets with the message."

### 4. Message: "What Does the Message Say?"

- The Campaign builder's step. Channel cards read "~{n} / month" (chosen) or "~{n} reachable / month", "~{n} opted in / month"; "Choose a trigger first" with none.
- Cost line: "Estimated Messaging Cost a Month", "{n} members, excludes Discount Given".

### 5. Review: "Is Everything Right?"

- Edit notice (edit only), then the rows of what is still missing, each with its step.
- **Pre-Send Readiness** (automation): credits (skipped here, HITL 3); WhatsApp "Within Meta's daily limit: about {n}
  members a day." or "Over Meta's daily limit: about {n} WhatsApp members a day, above {brand}'s {limit} daily cap."
  (a month's WhatsApp over 30 days); info "Once per member. {once text}"; info "Opted-out members excluded. …".
- **Now / After You Save** (Make It Automatic onto a set-up Automation only): columns "{name} Now", "After You Save";
  rows Voucher, Channels, WhatsApp template, SMS text, Push Notification (only when either side sends it), Timing; an
  unchanged cell reads "No change" (muted), a changed one bold.
- **The Flow** with an Edit link on each box but Trigger (locked) and Tracks.
  - Who reads "About {will} members a month", sub "Of {members} the trigger reaches, {outlets}".
  - Offer has the voucher's kind as its sub; Message "Template: {name}".
- **Cost**: "about {RM} a month", "Excludes Discount Given."

### The side card

- Trigger, Who and Offer: the **Flow** card.
  - Trigger: the trigger, or "Not set".
  - Wait: the timing sentence, ", at {HH:MM}" with a set time.
  - Who: "About {n} a month, {outlets}".
  - Offer: the voucher, or "No voucher: message only".
  - Message: the channels in the Tenant's order, numbered, each "about {n}" or "Not chosen".
  - Tracks: "Ordered After, within 14 days".
  - Each box but Trigger and Tracks goes to its step; the open step's boxes are grey.
  - Then "Each Month": Will Be Messaged and Messaging Cost ("Excludes Discount Given"); "—" with no channel.
- Message and Review: the phone preview.

### The main button

- "Turn On Automation" (new) or "Save Changes" (edit).
- Off while something is missing ("Fill in what is still needed above to turn it on." / "… to save.").
- On an edit, also off until something changes: "Change something to save."
- Send Test beside it, off with no channel.
- Toasts:
  - New: "{name} is on. It sends {timing}."
  - Edit, on: "Changes saved. They apply to the next member it sends to."
  - Edit, off: "Changes saved. It stays off until you turn it on."

## Make It Automatic (the Campaign page)

- Next Step row, for a Win Back Campaign only: **Make It Automatic**, button "Make It Automatic" (secondary).
  - Lapsed member set up and on: "Updates {name link} with this voucher and message after you review the changes." ("with this message" with no voucher).
  - Otherwise: "Sets up the Lapsed member automation with this voucher and message."

## The 14-day overlap (frame 3)

- A Campaign leaves out Members "a campaign or auto campaign with the same goal messaged in the last 14 days".
- GOAL_AUTO maps the goals: Win Back ↔ Lapsed member, First-Timers ↔ After first order.
- An Automation itself does no overlap check.
