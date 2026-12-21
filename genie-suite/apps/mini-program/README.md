# Mini program POC

A phone-sized web page for one Hungry House outlet: the menu, and a rewards card the Member adds to Apple Wallet or Google Wallet. A staff page records an order, and the new points balance is pushed to the card on the phone.

It answers one question: **can we issue loyalty cards to Apple Wallet and Google Wallet, and keep the points on them current, without our own Apple Developer or Google Wallet issuer account?**

## Run it

```bash
cp apps/mini-program/.env.example apps/mini-program/.env   # add WALLETWALLET_API_KEY, and PUBLIC_URL for the card's menu link
pnpm --filter @genie/mini-program dev                       # http://localhost:8003, and the LAN address it prints
pnpm --filter @genie/mini-program test
```

No dependencies: Node 24 and its built-in test runner. Without an API key, the menu and rewards still work, but no wallet card is issued.

## Try it on a phone

1. Get a key at <https://walletwallet.dev/signup/>. A new account gets a 30-day trial with Pro features; live updates need Pro.
2. Put the phone on the same Wi-Fi and open the LAN address the server prints. The phone reaches WalletWallet over the internet; WalletWallet never calls this server.
3. **Rewards** → enter a mobile number → **Add to Apple Wallet** (iPhone) or **Save to Google Wallet** (Android).
4. On a laptop, open `/staff` and record an order for the Member (e.g. RM 520).
5. The card on the phone updates: points, tier (520 points makes Silver) and "pts to next tier". On iPhone, a lock-screen banner says "You now have 520 points".

## How it works

| Piece | File |
|---|---|
| Menu: item names from `seed_eios_hh_item_unit_costs.csv`; **sample prices**, not Hungry House's | `data/menu.json` |
| Tiers and earn rates from `seed_eios_hh_loyalty_tiers.csv`; the pass body | `src/loyalty.js` |
| WalletWallet client: create and update a pass | `src/walletwallet.js` |
| Members in a JSON file (in the product, the CDP owns Members and the Points Ledger) | `src/members.js` |
| Routes | `src/app.js` |
| The CDP's consumer API: the client, the demo's routes, the `OrderCompleted` | `src/cdp.js`, `src/demo.js`, `src/orders.js` |

The pass carries the Member number (also its QR code), points, tier and points to the next tier. It carries **no phone or name**, so WalletWallet and the wallets hold no personal data. Every points change sends the whole pass again (`PUT /api/passes/<serial>`); WalletWallet pushes it to iPhones over APNs and patches the Google pass.

## Findings

From WalletWallet's docs (<https://walletwallet.dev/llms.txt>), still to be confirmed on real phones:

- **No developer accounts needed.** WalletWallet signs Apple passes with its own Pass Type ID and issues Google passes from its own issuer. The flip side: the pass is theirs, so on iPhone the pass's issuer and Pass Type ID are WalletWallet's, not Hungry House's.
- **Live updates work on both wallets with one call**, but are a **Pro** feature (US$39/month for 100,000 creates and updates a month; the free plan only creates passes). Apple shows our `changeMessage` on the lock screen; Google shows a generic banner.
- **"Add to Apple Wallet" goes through WalletWallet's hosted page** (`pass.walletwallet.dev/p/<serial>`), which picks the right button per device. A custom domain and our own branding on that page need the Business plan (US$99/month).
- **Branding on the card** (logo, our own colour, strip image) is Pro. The POC uses the free `orange` preset and no logo.
- **Our own certificates** can be attached later on Pro (`credentials`), so the passes become Hungry House's without changing the integration. Passes keep the signer they were created with, so switching later means reissuing.
- **Pass styles:** generic (default) or storeCard (when a strip image is set). No coupon style, so Vouchers would be generic passes.

## Demo: how a customer's data reaches the CDP

`/demo` (http://localhost:8003/demo) puts the mini program on a phone beside **what the CDP was sent**. This server plays the Mini Program Backend ([contract](../../docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md) §1): the page calls it, and it calls the CDP's consumer API with its own service token, keeping the Member Token in an HttpOnly cookie.

1. **Order:** add from the menu, then **Checkout**.
2. **Your phone:** enter the mobile number (and a name, email and a tick per channel) to earn points. The CDP sends a code; read it on the CDP's Fake phone (`/dev/fake-phone`). A phone that is no Member's yet is signed up: the CDP saves the Member, their consent per channel, and that they joined through the mini program at the outlet. The CDP takes no phone on a mini program order (contract §3.4), so the code comes first. **Continue as guest** skips it: the order is a Walk-in's.
3. **Pay:** a signed-in Member can spend points off the bill, which the CDP holds. **Pay** sends the `OrderCompleted`: the CDP saves the order, spends the points and the Member earns. **Payment fails** releases the points, and the CDP hears of no order.
4. **Open this Member in the CDP** shows what was saved (sign in to the CDP first).

Each call is listed with its headers, body and the CDP's answer, and what it saves. It needs the local stack (`bin/dev`), with the CDP's queue worker for the points to move. The CDP's outlet is `CDP_OUTLET_ID` (HH-BANGSAR).

## Calling the CDP's consumer API from a script

`scripts/consumer-flow.js` plays the Mini Program Backend against the CDP ([contract](../../docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md) §3): a Keycloak service token as `genie-mini-program`, Sign-in with a code, the Member Token checked with the CDP's JWKS, points held off the bill, then the `OrderCompleted` that spends them and earns new ones.

```bash
pnpm --filter @genie/mini-program consumer-flow --phone +60123456789               # asks for the code: /dev/fake-phone
pnpm --filter @genie/mini-program consumer-flow --phone +60100000001 --code 123456 # a Test Phone: also shows the balance after
pnpm --filter @genie/mini-program consumer-flow --phone +60123456789 --abandon     # the payment fails: the hold is released
```

`--outlet` (HH-BANGSAR), `--bill` in sen (4500) and `--points` (100; 0 for none) shape the order. It reaches the local stack as Hungry House by default; `CDP_URL`, `KEYCLOAK_TOKEN_URL`, `CDP_CLIENT_ID`, `CDP_CLIENT_SECRET` and `CDP_TENANT_ID` (in `.env`, say) point it elsewhere. Points move only once the CDP's queue worker processes the event.

## Not production

- Anyone with a Member's phone number can open their card, and the staff page has no sign-in. The CDP's consumer API (slice 13) signs Members in with phone + OTP.
- No Consent capture, no Malay or Chinese copy, no redemption, and one outlet's menu from a seed, not POS.
