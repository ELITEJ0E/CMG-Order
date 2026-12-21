# ADR-050: A promo code collects a copy of its Voucher into the Wallet; the POS takes no code

**Status:** Accepted. The user chose to build promo codes as CDP prototype v1.1 has them on 2026-12-10 (HITL 108, voucher builder plan C5: "build them"); the staff side built in slice V12a, collecting a code in V12b (§7).

**Date:** 2026-12-12

**Refines:** [ADR-041](041-discount-and-cash-vouchers.md) §3 (what issues a Voucher) and [ADR-049](049-direct-to-wallet-vouchers.md) §1 (how Members get it).

## Context

Prototype v1.1's builder has a third way to Members beside the catalogue and Direct to Wallet: **Promo Code** (`voucher-builder.html` `distBody`), either one code every Member shares (TEATIME50) or a batch of unique single-use codes, with who can collect it (any Member, new Members only, existing Members only). Its Voucher page has a Codes tab (Code Batches: batch, kind of code, codes, used, new members), and Add Voucher Codes (`add-voucher-codes.html`) makes another batch of unique codes for each place the Voucher is shared (Instagram, posters, a partner), with a prefix. HITL 108 held them while neither the POS contract nor the app's API took a code.

A code could be typed at the counter, as a discount the POS applies, or entered in the Mobile App, where it puts a copy of the Voucher in the Member's Wallet, used as any copy is. The POS contract takes no code, and every other Voucher is used from the Wallet (ADR-034: the CDP picks what an order uses).

## Decision

1. **A code collects, it does not discount.** A Member enters the code in the Mobile App; the CDP checks it and puts a copy of its Voucher in their Wallet, under the batch's one running Offer Issue (`code-batch:{id}`, source `promo_code`). The copy is then a copy like any other: the app holds it, the order uses it. The POS takes no code, and its contract does not change.
2. **How Members get it is stored** on the Voucher: `distribution` `promo_code`, with its kind (`shared` or `unique`), the shared code, or the unique count, prefix and suffix of its first batch, and who can collect it (`any`, `new`, `existing`). They are terms, fixed with the rest from the first copy collected (D9).
3. **Codes are kept as batches.** Create makes the first batch: the shared code, or the unique codes asked for. Add Voucher Codes makes another batch of unique codes for a place, with its own prefix, for a created Voucher that has not ended (a paused one too). A unique code is a prefix, six characters from an alphabet without look-alikes (no I, O, 0 or 1), and a suffix. Edit Terms before the first copy makes the first batch again when its code settings change; once a copy is collected, the batches stay.
4. **A code is the Tenant's forever.** No two codes of a Tenant are the same, whatever their Voucher's state, an ended one's included, so a code once printed can never collect another Voucher. Codes are kept in capitals, with spaces and dashes dropped, and compared that way.
5. **Nothing else gives it out.** A promo Voucher is never issuable: no Campaign, Automation, Reward, tier or referral can name it, and a draft something names cannot become one, so its page has no Campaigns tab. Its stage is Running (or Scheduled) from its first day, never Ready: its code batches give it. Send to Test Members still works, as v1.1 offers it: test copies only, which count in no figure and do not fix its terms.
6. **Staff see codes, not who collected them, in the Codes tab:** each batch's codes, the copies used, and the uses that were a Member's first order (New Members). A unique batch downloads as CSV (code, collected, the day), as v1.1 promises the full list.
7. **Collecting a code** (v1.1's How Promo Codes Work; consumer contract v0.27, `POST /members/{member_id}/voucher-codes`, the app's code-entry box). Any signed-in Member can enter one: the Member Token proves the phone (ADR-030), v1.1's "verified phone number". The CDP checks, in order:
   - **the wrong-code lock:** five unknown codes in a row lock code entry for the Member for 15 minutes, from the fifth. Only an unknown code counts (a real code refused for its state is not a guess). A run lasts an hour from its first unknown code, and a collect clears it. Each attempt is counted before its code is looked up and given back once the code turns out real, so attempts sent at once cannot all pass the lock: no more than five are looked up before it;
   - **its Voucher running:** not ended or past its last day, not paused ("Pausing the voucher stops the code at once") and its first day come;
   - **a unique code** not collected by another Member;
   - **once per Member:** a Member collects a Voucher once, by any of its codes, used or not ("Each member adds it once"); its caps then apply;
   - **who can collect it:** a new Member joined once the code went live, an existing one before; a code goes live at the later of its batch's making and the Voucher's first day, 00:00 Malaysian time, so a batch added later for Instagram counts as new the Members who joined since. Then Who Can Use It, as for every copy;
   - **its caps:** the total cap, and a stored limit per Member.

   The Voucher's row is locked before these checks, so the collects of one Voucher run one at a time: two Members on its last unique code, a shared code at its cap, or one Member's two taps. A unique code is then taken only while no copy has it, a conditional update, so it is never collected twice. Staff's Save Changes locks and reads the row again too, and decides from it whether the terms are fixed: a first collect lands wholly before the save, which then keeps the terms and the codes it fixed, or wholly after it. A code whose first batch the save made again while it was being collected is unknown, and not counted as a wrong code.

## Considered options

| Option | Why not |
|---|---|
| A code typed at the POS, applied as a discount | The POS contract takes no code, and its checkout calls were removed in v0.5; every Voucher is used from the Wallet (ADR-034) |
| Codes unique per Voucher only | A code reprinted after its Voucher ended would collect another one; a Tenant's code means one thing |
| Unique codes made when a Member collects one | Staff hand unique codes out (one per influencer, per receipt); they must exist, and download, first |
| Store the shared code on the Voucher only, with no batch | Batches give the Codes tab one shape, and the collect one lookup (`voucher_codes`) for both kinds |

## Consequences

- The consumer contract v0.27 (slice V12b) adds collecting a code (the app's code-entry box): one endpoint and its refusals, each with its own code (`promo_code_unknown`, `promo_code_locked`, `promo_code_expired`, `promo_code_paused`, `promo_code_not_started`, `promo_code_used`, `promo_code_already_collected`, `promo_code_not_eligible`, `promo_code_limit_reached`). The app team builds the box.
- Each collect is a copy under its batch's Offer Issue (`IssueSource::promoCode`), so who collected and when is the copy's Member and `issued_at`, and the Codes tab's Used and New Members read those copies.
- `voucher_code_batches` and `voucher_codes` in the customer database; a unique code row records the copy that collected it (`member_voucher_id`, `collected_at`).
- The Change Log records the Promo Code's terms and each batch added (`voucher.codes_add`); a download is not logged.
