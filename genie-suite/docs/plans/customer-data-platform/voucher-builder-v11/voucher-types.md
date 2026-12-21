# Voucher types: what each v1.1 type needs before the CDP can offer it

*2026-12-10. Research for the user's ask "we need to figure out all the voucher types, we need to enable this". This is the inventory a build plan starts from. Nothing here is built or decided.*

**Paths.** `P/` is the prototype in the main checkout: `genie-suite/docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`. Every other path is relative to this worktree (`genie-suite-voucher-builder`). `data.js` is one line, so its records are cited by code (`data.js` VCH-001). **(inferred)** marks a conclusion of mine that no source states.

## 0. At a glance

| Type | v1.1 builder tile | CDP today | Applies to | App backend change | Needs menu data | Size | Depends on |
|---|---|---|---|---|---|---|---|
| Percentage | yes | **built** (`discount` / `percent`) | whole bill, or the lines of some items | none | only for a category, and for names in the picker | S (category) | F1 for a category |
| Amount off | yes | **built** (`discount` / `amount`) | whole bill, or the lines of some items | none | the same | S (category) | F1 for a category |
| Cash (ours) | no (closest: Paid cash voucher, not drawn) | **built** (`cash`, ADR-041) | a payment after tax | none | no | none | the user's call on keeping it (plan group C) |
| Bonus points | yes | **built** (`bonus_points`, HITL 27) | points on the order, or on some items' share | none | the same | S (category) | F1 for a category |
| Buy 1 Free 1 | yes | greyed tile | lines | yes: `qty`, `unit_price`, `line_id`, apply each line's discount | names only | M | F2 |
| Free item | yes | greyed tile | one line, maybe added | yes, as above, and add a free line | names only (price, if the CDP adds the line) | M | F2, F3 for adding it |
| Member price | yes | greyed tile | lines | yes, as above | names; the menu price to check "below the menu price" | M | F2, F4 for the check |
| Buy X Get Y | yes | greyed tile | lines, maybe a category | yes, as above | names; categories | L | F2, F1, F3 |
| Bundle | yes | greyed tile | several lines together | yes, as above | names; the menu prices for "below the usual price" | L | F2, F4 for the check |
| Birthday | **no**, filtered out (`voucher-builder.html:243`) | a birthday Automation + `month_end` | as Free item | as Free item | as Free item | none, as a type | §3 |
| Paid cash / gift / product / meal voucher | **no**: `PAID_TYPES` is drawn by no page | nothing | sold, then used | yes, and a sale channel | product and meal: yes | XL, outside the CDP | §4 |

Shared foundations (§5): **F1** category eligibility, **F2** the line-level order and the per-line answer, **F3** a free line the app adds, **F4** the menu (names, categories, prices) from POS.

## 1. What every type shares

### 1.1 v1.1

- **Where it is used.** v1.1 uses vouchers at POS, Kiosk and the Mobile App (`P/voucher-data.js:11-12`, `USE_CHANNELS` `:45`). Ours: the mobile app only (POS contract v0.5, `contracts/genie-pos-cdp.md:27-30`; consumer contract §3.5, `contracts/genie-mini-program-cdp.md:274-276`). Every line-level type below would need POS and Kiosk to apply it too if that ever changes **(inferred)**.
- **Tax.** "Taken off the subtotal, before service charge and tax" is an Always On term for every voucher (`P/voucher.html:228`). The minimum spend is "Order subtotal before tax and service charge" (`P/voucher-builder.html:288`).
- **Minimum Spend** shows in Limits only for Percentage and Amount off (`MONEY_OFF`, `P/voucher-builder.html:245`, `:288`). Free item has its own Minimum Subtotal (`:218`). No other type has one.
- **Eligible Items** shows only for the types that do not name their own items (`ITEM_TYPES`, `P/voucher-builder.html:101-102`, `:270`). It is one choice: All menu items, one category, or one item (`renderItemPicker` single mode with `allowAll`, `allowCategory`, `:270`; `P/kit-fields.js:543-556`).
- **Stackable** is a switch: "Can be used with other vouchers on the same order" (`P/voucher-builder.html:295`). A second flag, `stackPtc`, is stored as `true` (`:22`, `:596`) and no page draws it. The name suggests points-to-cash **(inferred)**.
- **What is stored** on Create (`P/voucher-builder.html:590-600`): `type`, `benefit` (the summary text), `pct`, `maxOff`, `minSpend`, a `deal` object (`amt, buyItem, buyQty, getItem, getQty, getKind, getPct, freeItem, price`), `bundle`, `bprice`, `mult`, `bonusItems`, and `items` (`:600`: the item-led types write their own items into it).
- **Estimated Cost** (`P/voucher-data.js:321-349`): the most one use can cost, "at menu prices (SCHEMA.menu)", times the audience (`P/voucher-builder.html:395-405`, `:494-500`). Item-led types need the item's menu price (`itemPrice`, `P/voucher-data.js:328`). Without a price it falls back to the modelled cost (`:347`).
- **Menu.** The picker and prices come from `SCHEMA.menu`: 30 items in 13 categories, with `id`, `code`, `name`, `category` and `price` (`P/schema.js:16-63`), lifted from the EIOS menu export.
- **The wallet card** never shows the type to members (deck p.06, "Members never see types such as Percentage or Free Item"). It shows only the summary text (`P/voucher-builder.html:443-447`).

### 1.2 Ours

- **Terms** (`apps/cdp/app/Customer/Vouchers/Terms.php:37-56`): `kind` (`discount`, `cash` or `bonus_points`), `discountType` (`amount` or `percent`), `amount`, `percent`, `maxDiscount`, `minSpend`, the dates, `outletIds`, `orderTypes`, one `days` / `startsAt` / `endsAt` window, `menuItemIds`, `usesPerMember` / `usesPeriod`, `stackable` and `pointsMultiplier`. The columns fixed at first issue are `Voucher::TERMS` (`Voucher.php:61`).
- **`Terms::discount`** (`Terms.php:86-107`): bonus points take 0 off. Cash takes `min(amount, amountDue)`. A discount takes a percent, capped by `maxDiscount`, or an amount, of a base. The base is `amountDue`, or with `menuItemIds` the lines' net for those items (`Order::netOf`, `Order.php:42-52`). The result is capped at `amountDue`.
- **`Terms::notApplicable`** (`Terms.php:117-135`) checks, in order: the dates, the hours, the outlet, the order type, the minimum spend against `amountDue`, then `NoEligibleItems` (the lines' net for the items is 0), then `NotWithPromotions` (discount kind only, as the Tenant setting says, ADR-041 §8). `NotApplicable` has 11 reasons (`NotApplicable.php:8-42`).
- **The order the app describes** (`Order.php:18-24`): `outletId`, `orderType`, `amountDue`, `lines` as `{item_id, net}`, and `promotionDiscount`. The requests take exactly that: `lines.*.item_id` and `lines.*.net` (`Consumer/Http/HoldVoucherRequest.php:44-46`, `WalletRequest.php:32-34`). Neither takes `qty`, `unit_price`, `line_id` or `category_id`.
- **A hold** (`VoucherHolds.php:45-147`) refuses an item discount sent without lines (`lines_required`, `:75-77`). It stores one figure, `reservations.discount` (`:138`). Stacked discounts come off what the others leave of `amountDue` (`Order::less`, `Order.php:30-35`).
- **Gap, observed in the code.** `Order::less` lowers `amountDue` but leaves `lines` as they were. Two stackable item discounts on the same lines are therefore each worked out on the full line net. Only the cap at `amountDue` (`Terms.php:106`) bounds them, so together they can take more off those lines than the lines are worth. Line-level types make this worse. F2 has to track what is left of each line.
- **POS lines are already rich.** `OrderCompleted` lines carry `line_id, item_id, category_id, combo_id, qty, unit_price, promotion_discount, voucher_discount, net` (`contracts/genie-pos-cdp.md:235-237`). The CDP stores them all (`Orders/PosOrderLine.php:13-26`; `Pos/ApplyPosEvent.php:228-231`). Only the consumer API, the app's side, is thin.
- **Reporting.** Voucher performance reads `reservations.discount` per use, with the order's `gross` as sales (`VoucherPerformance.php:21-23`, `:225-238`). Voucher ROI counts only the uses that took a discount (`:276-305`), as v1.1's `salesD` does (`P/voucher-model.js:75-78`). Campaign results and the warehouse read the order's `voucher_discount` and `cash_voucher_paid` totals (`data-pipeline/dbt/cdp/models/staging/stg_cdp__pos_orders.sql:13-37`; `marts/cdp_campaign_results.sql:52-76`). A line-level type changes neither, as long as POS reports the discounted lines and the total **(inferred)**.

### 1.3 Menu data: what the CDP has

- **No names, categories or prices of its own.** `OrderNames::of` returns empty maps, and every ID shows as itself (`Orders/OrderNames.php:5-21`). The builder takes typed "Menu Item IDs" (`resources/js/pages/Vouchers/Edit.vue:782`; `SaveVoucherRequest::MAX_MENU_ITEMS` 200, `:29`). `DiscountType.php:5-7` still says "no item or category rules until Genie POS publishes its menu".
- **POS menu API: proposed, not confirmed.** It would be `GET {pos}/api/v1/menu` plus a `MenuPublished` webhook (`contracts/genie-pos-cdp.md:305`; open question 3, `:362`).
- **What exists elsewhere.**
  - The CDP's order lines carry `item_id`, `category_id` and `unit_price` as sent (`PosOrderLine.php`). The last price seen per item could stand in for a menu price **(inferred)**.
  - The demo tenant generator has a menu, but the seeder keeps only its IDs (`database/seeders/DemoTenantSeeder.php:382-396`).
  - The Dashboard's warehouse has the Hungry House EIOS menu (`data-pipeline/dbt/dashboard/models/core/dim_products.sql`, `dim_product_list_prices.sql`, `dim_menu_combos.sql`). It is another source, not keyed by Genie POS item IDs **(inferred)**.

## 2. Each type

### 2.1 Percentage

1. **v1.1**
   - Fields: Discount (%) and Maximum Discount per Order (RM, optional), stacked (`P/voucher-builder.html:210`). At 40% or more with no maximum, the warning reads "At 40% or more with no maximum, a large group order has no ceiling on the discount." (`:211`).
   - Validation: "Enter a discount between 1% and 100%." (`:132`, `:150`).
   - Summary: "{pct}% off {the order | item | category}, up to RM {max}" (`:115`, `:119`).
   - Eligible Items (`:270`) and Minimum Spend (`:288`) apply.
   - Cost: pct × the first item's menu price, or × max(RM 38 average order, minimum spend), capped at the maximum (`P/voucher-data.js:334-337`).
2. **Checkout.**
   - Bill level, or the lines of the eligible item or category.
   - Every qualifying unit is discounted **(inferred)**. v1.1's estimate prices only one item (`:335`), and no page says how many units.
   - It comes before tax (`P/voucher.html:228`). The POS promotion setting applies (ADR-041 §8).
3. **CDP.**
   - Built for the whole bill and for listed items (`Terms.php:100-102`).
   - Missing: a **category**.
     - Terms: a new `menu_category_ids` column (or a typed `eligible` set).
     - Logic: `Order::netOf` would need to match categories.
     - API: `lines.*.category_id` (F1).
   - Reporting: no change.
4. **App backend:** nothing new for items. A category needs `category_id` on each line.
5. **Menu:** the picker's names and categories (F4). Until then IDs are typed, as today.
6. **Size:** S for a category, given F1.

### 2.2 Amount off

1. **v1.1**
   - Field: Amount Off (RM), with the hint "Set a minimum spend in Limits to keep it off very small orders." (`P/voucher-builder.html:212`).
   - Validation: "Enter an amount off above RM 0." (`:133`, `:151`).
   - Summary: "RM {amt} off {target}" (`:120`).
   - Cost: the amount (`P/voucher-data.js:338`).
2. **Checkout:** as Percentage. On items, at most their lines' net (`Terms.php:103`).
3. **CDP:** built. A category is the same gap as for Percentage.
4. **App backend:** none.
5. **Menu:** as Percentage.
6. **Size:** S for a category.

### 2.3 Cash voucher (ours)

1. **v1.1:** not in `TYPES` (`P/voucher-data.js:21-31`). The closest is "Paid cash voucher" in `PAID_TYPES` (`:32-33`), which no page draws (§4).
2. **Checkout:**
   - A payment after tax. Several can pay one order, and a value above what is left is forfeited (ADR-041 §1-2).
   - The hold's `amount_due` is what is left after tax and the other payments (`HoldVoucherRequest.php:34-39`).
   - POS lists it as a `cash_voucher` payment with its `reservation_id` (`contracts/genie-pos-cdp.md:261`, `:269`).
3. **CDP:**
   - Built (`Terms.php:95-97`; `VoucherHolds.php:105-117`).
   - Reported as `cash_voucher_paid`, a cost in Campaign ROI (ADR-041 §7, §9).
   - Outstanding value is not reported (ADR-041, Consequences).
4. **App backend:** already in the contract (v0.20).
5. **Menu:** no.
6. **Size:** none. Whether it stays as a tile is plan group C (`plan.md`, "Not built here").

### 2.4 Bonus points

1. **v1.1**
   - Fields: Points Multiplier, with presets 2x to 5x and Custom (default 6, minimum 1.5, step 0.5) (`P/voucher-builder.html:221-223`), and Applies To: all, one category or one item (`:224`).
   - Validation: "Enter a multiplier of 1.5x or more." (`:137`, `:158`).
   - Summary: "×{mult} points on {the order | items}" (`:124`). No Minimum Spend (`:245`, `:288`).
   - Cost: (mult − 1) × the order ÷ 100, "at 100 points = RM 1" (`P/voucher-data.js:346`). Its sales are left out of Voucher ROI (`P/voucher-model.js:75-78`).
2. **Checkout:** nothing comes off the bill. Points are added when the order settles.
3. **CDP:**
   - Built (`VoucherKind.php:16-20`).
   - The bonus is flat at the base rate, on what the order earns on or on the items' share of it (`BonusPoints.php:14-89`). It is refused with `no_points_earned` where the order earns nothing (`:33-42`).
   - The multiplier runs from 150 to 1000 in steps of 50 (`SaveVoucherRequest.php:77`). v1.1 sets no maximum.
   - Gaps: a category for Applies To (F1). The CDP never counts the points' value as a cost in Voucher reports; v1.1 estimates it before launch only.
4. **App backend:** none (consumer contract §3.5, `:274`).
5. **Menu:** as Percentage.
6. **Size:** S for a category.

### 2.5 Buy 1 Free 1

1. **v1.1**
   - Field: Item, a single item with no category (`P/voucher-builder.html:213`), and the hint "The free one is the same item."
   - The tile says otherwise: "Buy an item, get one free: the same item or another." (`P/voucher-data.js:23`). The sample VCH-022's kind is "Buy 1 Free 1 (same item)" (`:82`).
   - Validation: "Choose the item to buy." (`:134`, `:152`).
   - Summary: "Buy one {item}, get one free" (`:121`).
   - Stored as `deal.buyItem`, with `items` = that item (`:593`, `:600`). No Eligible Items, no Minimum Spend (`:270`, `:288`).
   - Cost: one unit at menu price (`P/voucher-data.js:339`). Samples: VCH-004, VCH-007 and VCH-009 (`data.js`).
2. **Checkout**
   - Line level. The order needs at least 2 units of the item, on one line (`qty` ≥ 2) or several.
   - The discount is one unit's price. Whether that is `unit_price`, or the line's net ÷ qty after a POS promotion, is open.
   - Several qualifying units, say 4: one free unit per use **(inferred)**. v1.1 counts uses per member (`:289-291`) and says nothing per order.
   - It comes before tax. The promotion setting applies.
   - Stacked with another discount on the same line, it needs F2's "what is left of each line".
3. **CDP**
   - Terms: a mechanic and its item. Either new columns (`mechanic`, `buy_item_ids`, `buy_qty`, `get_item_ids`, `get_qty`) or a typed deal. **(inferred)** The same columns would serve Buy X Get Y.
   - Logic: `discount` takes the cheapest qualifying unit's price **(inferred)**. `notApplicable` gets a new reason for too few units, such as `not_enough_items` **(inferred)**, beside `NoEligibleItems`.
   - API (F2): lines need `line_id`, `qty` and `unit_price`, and the answer needs each line's discount. Consumer contract §6.1-6.2 (`genie-mini-program-cdp.md:493-494`) proposes exactly this. Its `category_id?` is unused here.
   - Reporting: the total stays `reservations.discount`, and POS reports each line's `voucher_discount`, already stored (`ApplyPosEvent.php:231`).
4. **App backend:** send each line's `line_id`, `qty` and `unit_price`; apply the per-line answer; show the free unit.
5. **Menu:** names for the picker only. At checkout the price comes from the app's `unit_price`. The pre-launch Estimated Cost needs a price, which the last `unit_price` seen could supply **(inferred)**.
6. **Size:** M, on F2.

### 2.6 Buy X Get Y

1. **v1.1**
   - Fields (`P/voucher-builder.html:214-217`):
     - Buy (Qty), and Of Item: an item **or a category**.
     - Get (Qty), and Of Item: an item only.
     - Tabs Free or At a Discount; for a discount, "Discount on the Items They Get" (%).
   - Validation (`:135`, `:153-155`):
     - quantities of 1 or more, and both items;
     - "Enter a discount between 1% and 99%.";
     - the step-error text and `benefitMissing` agree on below 100.
   - Summary: "Buy {n} × {item} (or "from {category}"), get {m} × {item} free (or "at {pct}% off")" (`:122`).
   - Stored: `deal.buyItem/buyQty/getItem/getQty/getKind/getPct`, and `items` = buy and get (`:593`, `:600`).
   - Cost: getQty × the get item's price × the share (`P/voucher-data.js:340-341`). Sample VCH-006: "Buy two 2 Pieces Chicken Combos, get Small Fries free" (`data.js`).
2. **Checkout**
   - Line level. It needs buyQty units of the buy item or category, then getQty units of the get item.
   - When the get item is also a buy item, it needs buyQty + getQty units **(inferred)**.
   - The get item may not be in the cart: the app adds it (F3), or the customer must add it.
   - Which units are free when the units differ in price is open. The usual rule is the cheapest **(inferred)**.
   - One application per use **(inferred)**. Before tax; the promotion setting applies.
3. **CDP**
   - Terms: the B1F1 columns plus `get_percent`, and a buy category.
   - Logic: match the buy set, then pick the get units.
   - API: F2, plus `category_id` per line (F1), plus §6.2's `add`.
   - Reporting: as B1F1.
4. **App backend:** as B1F1, and add a line the CDP names (F3).
5. **Menu:** categories for "from a category", in the picker and at checkout. The app could send `category_id` (§6.1). The picker needs F4 or typed IDs.
6. **Size:** L, on F1, F2 and F3.

### 2.7 Free item

1. **v1.1**
   - Fields (`P/voucher-builder.html:218-219`): Free Item (one item), and Minimum Subtotal (RM, optional), with the hint "Before tax and service charge, not counting the free item."
   - Validation: "Choose the free item." and "Enter an amount of RM 0 or more." (`:136`, `:156-157`).
   - Summary: "A free {item}[ with a subtotal of RM {min} or more]" (`:123`).
   - Cost: one unit at menu price (`P/voucher-data.js:342`). Sample VCH-026, "New Tier Treat: Free Iced Lemon Tea", has no cost (`:86`).
2. **Checkout**
   - The item's line, one unit.
   - If the item is not in the cart, the app adds it at no charge (§6.2 `add`), or the customer must add it first.
   - The minimum subtotal **leaves out the free item**. Ours checks `min_spend` against all of `amount_due` (`Terms.php:130`). Lines are needed to take the free unit out.
   - Before tax. Whether the free unit's menu value counts in sales (`gross`) is open (§6).
3. **CDP**
   - Terms: `free_item_id` (or the B1F1 `get_item_ids` with buy qty 0) **(inferred)**.
   - Logic: discount = one unit's price. The minimum spend is checked on `amountDue` less that unit.
   - API: F2. For an added line, F3. §6.2's `add` carries a `unit_price` the CDP cannot know without F4: the app should price the added line **(inferred)**.
   - Reporting: as B1F1.
4. **App backend:** F2, plus adding the free line or asking the customer to add it.
5. **Menu:** names in the picker. A price only if the CDP prices an added line.
6. **Size:** M. It is the cheapest line-level type when the item must be in the cart; adding it is F3.

### 2.8 Member price

1. **v1.1**
   - Fields: Item (one item), and Member Price (RM), with the hint "Menu price: RM {price}" (`P/voucher-builder.html:220`).
   - Validation: "Enter a member price above RM 0." and "Member price must be below menu RM {price}." (`:139`, `:161-162`). This needs the menu price.
   - Summary: "{item} for RM {price} (usually RM {menu})" (`:126`).
   - Stored as `deal.freeItem` (the field is reused) and `deal.price` (`:593`).
   - Cost: the menu price less the member price (`P/voucher-data.js:343`).
2. **Checkout**
   - Line level. Discount = max(0, the unit's price − member price).
   - One unit per use, or every unit on the order, is open (§6).
   - Outlet and order-type prices differ in practice **(inferred)**, so the discount varies by order. If a unit costs less than the member price, nothing comes off: not applicable, or 0 **(inferred)**.
   - It combines naturally with v1.1's "Member offer", which "Applies by itself at checkout" (`P/voucher-data.js:40`) **(inferred)**.
3. **CDP**
   - Terms: `item_ids` and `member_price` (sen).
   - Logic: as above.
   - API: F2.
   - The builder's check needs F4. Without it, the check could fall back to the last `unit_price` seen, or be left out, with checkout capping the discount at 0 **(inferred)**.
4. **App backend:** F2.
5. **Menu:** the menu price for the builder's check and hint (F4). Not needed at checkout.
6. **Size:** M, on F2. The check waits for F4.

### 2.9 Bundle

1. **v1.1**
   - Fields: Bundle Price (RM), with the hint "Usual price: RM {sum}", and Items Included, picked several at once (`P/voucher-builder.html:225-228`).
   - Validation: "Choose at least 2 items for a bundle.", "Enter a bundle price above RM 0." and "Bundle price must be below usual RM {sum}." (`:138`, `:159-160`). The last needs menu prices.
   - Summary: "{a} + {b} for RM {price} (usually RM {sum})" (`:125`).
   - Stored: `bundle` and `bprice` (`:596`).
   - Cost: the usual sum less the bundle price (`P/voucher-data.js:344-345`).
   - The sample VCH-025, "Festive Family Feast RM 10 Off", is a Bundle whose benefit reads as an amount off (`:85`). It does not follow the builder's mechanic.
2. **Checkout**
   - Every item present, one unit each. Discount = Σ unit prices − the bundle price.
   - That discount must be **spread over the lines** so each line's `voucher_discount`, and a later partial refund, add up. The rule is open (§6).
   - One bundle per use **(inferred)**.
   - It overlaps POS combos: lines carry `combo_id` (`contracts/genie-pos-cdp.md:236`) **(inferred)**.
3. **CDP**
   - Terms: `bundle_item_ids` and `bundle_price`.
   - Logic: match the set, then allocate the discount.
   - API: F2 with each line's answer.
   - Reporting: per line from POS.
4. **App backend:** F2. It shows the bundle as discounted lines.
5. **Menu:** names in the picker. Prices for the builder's "below the usual price" check (F4).
6. **Size:** L, on F2, with the allocation rule. The check waits for F4.

### 2.10 Birthday

1. **v1.1**
   - Listed in `TYPES` (`P/voucher-data.js:22`), but **the builder removes it**: `var TYPES=V.TYPES.filter(... t.k!=='Birthday')` (`P/voucher-builder.html:243`).
   - It is a Free item in all but name: the same Free Item field (`:229`), validation (`:136`, `:156`) and cost (`P/voucher-data.js:342`). Summary: "A free {item} in the member's birthday month" (`:127`).
   - Its validity "Birthday month" is `validity 0` (`:69`, `:440`), which no Valid For tab offers (`:278`).
   - Only the seeded VCH-001 has it: type Birthday, issued "Automated: birthday", validity "Birthday month", 2 Pieces Chicken (`data.js`). It is issued by `ISSUE` "Automated: birthday" (`P/voucher-data.js:37`).
2. to 5. As Free item (§2.7). The birthday part is how it is issued and how long it lasts, not what it takes off.
6. **Size:** none as a type (§3).

## 3. Should "Birthday" be a type?

**No (recommendation).**

- v1.1's own builder does not offer it (`:243`). What it adds over Free item is the issuer (a birthday Automation) and the validity (the birthday month).
- We have both. `AutomationTrigger::Birthday` has the timings MonthStart, DaysBefore and OnTheDay (`apps/cdp/app/Automations/AutomationTrigger.php:24-25`, `:81`), and `Validity::MonthEnd` lasts from issue to the end of that month (`Validity.php:20`, `:32`; ADR-041 §5).
- A birthday Voucher is then any type, usually Free item, given by a birthday Automation with To Month End.
- Its type filter on All Vouchers can read the issuer, as v1.1's `distName` does for issue methods (`P/voucher-data.js:384-385`) **(inferred)**.

One catch, found in the code: `month_end` counts from the day of issue. A birthday Automation set to "7 days before" a birthday on the 3rd issues in the month before, and the copy expires before the birthday month starts. That is `Validity::copyDays`, with `issuedOn->endOfMonth()` (`Validity.php:32`). Either To Month End is offered only with MonthStart, or a "birthday month" validity counts from the birthday **(inferred fix)**.

## 4. PAID_TYPES: vouchers sold to customers

- **No page draws them.** `PAID_TYPES` is declared (`P/voucher-data.js:32-33`) and exported (`:664`), and no page or script in `P/` reads it (grep over `P/`).
- The one paid record, VCH-011 "RM 50 Gift Voucher" (type "Paid gift voucher", issue "Sold to members", validity 12 months, `data.js`), has `status: "later"`, with the note "Configured here; selling it and its finance handling come in a later Back of House release". `later` records are dropped from every list (`P/voucher-data.js:72-73`, G122). VCH-010 "RM 5 Off Delivery" is the other `later` record.
- **How they relate to our Cash voucher (ADR-041):**
  - **The same at checkout** for paid cash and gift vouchers **(inferred)**: a fixed value that pays after tax like money. That is our `cash` kind (ADR-041 §1-2).
  - **Different everywhere else.**
    - Ours is given out, by Campaigns, Automations and Rewards, never sold. It is used once, the rest forfeited, with no balance (ADR-041, "Considered options").
    - ADR-041 §9 counts what it paid as a marketing cost.
    - A sold voucher is the customer's prepaid money. Selling it is revenue held as a liability until used, and using it is not a cost **(inferred accounting)**. It needs a point of sale, a payment, refunds, expiry and breakage rules, and probably a balance.
  - **Paid product and meal vouchers** are a prepaid item: at checkout like Free item (§2.7), on the finance side like the above **(inferred)**.
  - Today the POS records a paper or gift voucher as payment `other`, named in `provider` (`contracts/genie-pos-cdp.md:261`; ADR-041 §7, "There is no paper or gift voucher method yet").
- **Recommendation:** leave them out of this build. v1.1 shows none, and they belong to the Back of House or Back Office release that sells them.

## 5. Ordering

Cheapest first. Each step lists what it unlocks.

1. **Done:** Percentage, Amount off, Cash and Bonus points, on the whole bill or listed item IDs.
2. **F1, category eligibility (S).**
   - Add `category_id` per line to both consumer requests, and category IDs to the terms.
   - Gives v1.1's "Category: X" in Eligible Items and Applies To, for Percentage, Amount off and Bonus points. Bonus points can use POS lines' `category_id` already stored.
   - The app backend only adds a field. The picker types IDs until F4.
3. **F2, the line-level order and the per-line answer (L, mostly outside the CDP).**
   - Consumer contract §6.1-6.2: lines with `line_id`, `qty` and `unit_price`, and the reservation's `lines: [{line_id, discount}]`.
   - The CDP part:
     - a `mechanic` and its deal columns;
     - per-line remaining nets in `Order` (fixes the stacking gap in §1.2);
     - an allocation rule;
     - new `NotApplicable` reasons;
     - the Wallet's `applicable` per mechanic.
   - The app backend applies and shows each line's discount. This needs the Mobile App Backend team's agreement first (§6, `genie-mini-program-cdp.md:498`).
   - **F2 unlocks Buy 1 Free 1, Free item (item in the cart) and Member price together**, as single-item, one-unit mechanics. Then Bundle (several items and the allocation) and Buy X Get Y (quantities and categories, so also F1).
4. **F3, a free line the app adds (M, app side).** Free item and Buy X Get Y when the item is not in the cart. §6.2 `add`.
5. **F4, the POS menu API (POS team; CDP side M).** It brings:
   - names in every picker (`OrderNames::of`);
   - categories;
   - the menu price for Member price's and Bundle's "below the menu price" checks;
   - the Estimated Cost of item-led types.

   It is not needed at checkout, where the app sends prices. Until then, IDs are typed and the price checks are left out or use the last price seen.
6. **Birthday:** no build. At most a preset of Free item, a birthday Automation and To Month End, and the timing fix in §3.
7. **Paid types:** not in this build (§4).

## 6. Open questions

1. Can the Mobile App Backend send each line's `line_id`, `qty`, `unit_price` and `category_id`, and apply a per-line answer? This is consumer contract §6 (not agreed).
2. Will the app add a free line the CDP names, and price it itself?
3. Buy 1 Free 1: same item only (`voucher-builder.html:213`), or "the same item or another" (`voucher-data.js:23`)?
4. Per use, does a line mechanic apply once per order, or as many times as the cart qualifies?
5. Which units are free or discounted when qualifying units differ in price: the cheapest, or the most expensive?
6. Is a line mechanic worked out on `unit_price`, or on the line's net after a POS promotion?
7. Are line mechanics refused with a POS promotion, as discounts are (the Tenant setting, ADR-041 §8)?
8. Member price: one unit per use, or every unit on the order?
9. Bundle: how is its discount spread over the lines, for `voucher_discount` and partial refunds?
10. Do a Bundle and POS combos (`combo_id`) overlap?
11. Free item and B1F1: does sales (`gross`) count the free unit at menu price?
12. Should the cost of bonus points (their RM value) show in Voucher reports, as v1.1's estimate counts it?
13. When will POS publish the menu API (POS contract §5, question 3), and are its item IDs stable?
14. Does To Month End stay, given the "days before" catch in §3?
15. Do Paid vouchers belong to the Back Office or Back of House roadmap, not the CDP?
16. Should HITL 27's wording be corrected? Today it says "each needs the POS to apply it", but since POS v0.5 it is the app's backend.
