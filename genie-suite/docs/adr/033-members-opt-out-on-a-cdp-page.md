# ADR-033: Members opt out on a CDP page; SMS carry no opt-out line

**Status:** Accepted. The user decided it, and approved its design ("yes build it"), on 2026-10-30; built as [slice 9b](../plans/customer-data-platform/archive/midfi-build/slices/09b-opt-out-page.md).

**Date:** 2026-10-30

**Supersedes:** the "or by replying STOP" in [ADR-023](023-member-consent-defaults-to-yes.md) §4 and its first *Consequence*; slice 9's D5, D10 and D16.

## Context

ADR-023 lets every channel default to yes at sign-up, because a Member can always opt out: in the app, or by replying STOP. Slice 9 built the STOP path and ended every SMS with "Reply STOP to opt out".

But iSMS, the only gateway, forwards no replies in Malaysia, and no two-way number has been confirmed. A STOP sent today reaches no one. The review log (group F) first chose a link in each SMS instead.

The mini program has no account: since group A it is the app's only. A customer proves their phone with a code at checkout, and the Mini Program Backend keeps the Member Token the CDP returns (ADR-030). So non-app Members had no way to opt out at all.

## Decision

1. **A Member opts out on a page in the CDP.** It withdraws marketing on every channel at their Tenant, and tells them so. There is no form and no choice.
2. **From the mini program, the Member Token identifies the Member.** The Mini Program Backend opens the page in a new tab by posting the token to `POST /o`. The CDP checks the token it signed, and needs no stored token and no new API call. The token goes in the body, never in a URL, because it is valid for hours or days (12 hours for the mini program since contract v0.22, 30 days before).
3. **A marketing SMS is `RM0` and staff's text.** There is no STOP line, and no link for now. An SMS link can open the same page later, with a short token of its own.
4. **STOP replies are not handled.**

## Considered options

| Option | Why not |
|---|---|
| Keep "Reply STOP to opt out" | No gateway forwards replies in Malaysia, so the line is untrue |
| The page in the mini program | An SMS link could not reach it later, and each channel would build its own |
| A stored opt-out token per Member, which the mini program asks the consumer API for | One more table and one more call, when the Member Token already proves who the Member is. It may still come with the SMS link. |
| The Member Token in the page's URL | A 30-day token left in browser history and server logs |
| The page asks for the phone and a code | A step most Members would not finish. The mini program has already checked the phone. |
| A toggle per channel | The user asked for a page that just says it is done |

## Consequences

- Staff get the line's 22 characters back: 149 for their text instead of 127.
- Members who use the mini program or the app can opt out. **POS sign-ups who use neither still cannot,** until the SMS link or a staff-recorded withdrawal comes. ADR-023's default of yes assumes a way out. PDPA 2010 s.43 gives a right to stop direct marketing (to be confirmed with whoever owns the privacy notice). Settle it before the first real Broadcast.
- The CDP serves its first public endpoint with no sign-in and no CSRF cookie. It is throttled, acts only on a valid Member Token, and shows only the Tenant's name. Anyone holding a Member's token could opt them out, and nothing more.
- The Member Token now leaves the Mini Program Backend once, in a form the Member's own browser submits. Until now it never reached the phone (consumer contract §2).
- Only the app can turn marketing back on.
- Consent rows already recorded with `stop_reply` stay as history.

## Related

- [ADR-023](023-member-consent-defaults-to-yes.md), [ADR-025](025-cdp-customer-api.md), [ADR-028](028-sms-delivery-in-the-customer-api.md), [ADR-030](030-cdp-issues-member-tokens.md)
