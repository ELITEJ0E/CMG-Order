# ADR-037: An opt-out link in every marketing SMS, and opting back in on the page

**Status:** Accepted. The user asked for it and decided where the link goes and what opting in restores on 2026-11-02; built as [slice 9d](../plans/customer-data-platform/archive/midfi-build/slices/09d-opt-out-link.md).

**Date:** 2026-11-02

**Supersedes:** in [ADR-033](033-members-opt-out-on-a-cdp-page.md), §3's "no link for now", and the *Consequences* "POS sign-ups who use neither still cannot" and "Only the app can turn marketing back on".

## Context

ADR-033 moved opting out to a page in the CDP, opened by the mini program with the Member Token, and dropped every opt-out line from SMS. That left Members who use neither the mini program nor the app (POS sign-ups) with no way out, while ADR-023's consent defaults to yes on the promise of one. PDPA 2010 s.43 gives a right to stop direct marketing, and Malaysia's Content Code expects a commercial SMS to carry a working opt-out. It had to be settled before the first real Broadcast.

The user asked for a page reached by a link, which opts the Member out, with a button to opt back in.

## Decision

1. **Every marketing SMS ends with `Opt out: {base}/o/{code}`,** where the code is the Member's own: 10 random alphanumeric characters, kept for good, unique across Tenants. Sign-in codes carry none. Push carries none, since only app users get it and the app has its own switch.
2. **Opening the link asks; one tap on *Opt out* opts the Member out** of marketing on every channel at that Tenant. Link previews and virus scanners open links, and some run scripts, but they press no buttons, so they opt no one out.
3. **The page offers *Opt in again*,** which turns back on exactly the channels the opt-out turned off, and nothing else. After it, the page offers *Opt out* again.
4. **The Customer API adds the link when each SMS is sent,** since the code lives with the Member. Each number gets its own text in the same gateway request.

## Considered options

| Option | Why not |
|---|---|
| One link per Broadcast, and the page asks for the phone and a code | A step most Members would not finish, and each costs an SMS |
| The Member Token in the link | Hundreds of characters, and valid for only 30 days (12 hours for the mini program's, since contract v0.22) |
| A signed token per message | Longer than a stored code, and an old SMS's link would need its own expiry rules; a stored code does the same with 10 characters |
| Opt out on the `GET` itself | A messaging app's link preview would opt the Member out |
| The page posts the opt-out itself, by script, as soon as it opens | Built first, then dropped (2026-11-02): a virus scanner that runs scripts would opt the Member out unseen, and email senders see exactly this with Microsoft Defender |
| Opt in turns on every channel | Grants channels the Member never agreed to |
| Staff record a withdrawal on request | Still worth having, but it needs the Member to call or ask in person; the link needs nothing |

## Consequences

- Staff's text is shorter by the link line, whose length depends on `OPT_OUT_LINK_BASE`: about 30 characters with a short domain. A short domain is worth registering.
- Every Member who gets a marketing SMS can opt out from it, POS sign-ups included.
- Anyone holding one of a Member's SMS can opt them out or back in at that Tenant, and do nothing else. The code signs no one in and shows nothing of the Member.
- A scheduled Broadcast written for the longer limit is refused when it is due, never sent in two parts or without the link.
- `members.opt_out_code` stays in the Customer API's database; the warehouse load's column grants leave it out.

## Related

- [ADR-023](023-member-consent-defaults-to-yes.md), [ADR-025](025-cdp-customer-api.md), [ADR-028](028-sms-delivery-in-the-customer-api.md), [ADR-033](033-members-opt-out-on-a-cdp-page.md)
