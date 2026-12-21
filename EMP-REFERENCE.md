# CMG Order 2.0 | EMP implementation notes

## Evidence available on 19 December 2026

I recovered a 2,700-line SubwayMenuPage component in the 24 November saved text, the 23 October UseVoucher source, two versions with category filters and the earlier voucher text. These are client snapshots. The November 25 back-office discussion describes qrGenerator.tsx under dashboard/settings/qr_generator, the multi_store mapping and the difference between storeID and session storeId. I could not inspect the complete emp-app or emp-bo-web repository, server routers or deployment configuration. The archived FeedMe review is in REVERSE-ENGINEERING.md.

The package excludes the private reference files. New source in src/emp.ts contains typed request builders based on the call sites below. The back office calls qrLink. The eight other builders are for future integration, with no default transport or real account values.

## Customer behaviour mapped to CMG

| Evidence | CMG implementation |
| --- | --- |
| SubwayMenuPage lines 343–395, 721–785, 2605–2650 | Search stays visible. Search results update independently of the input. A category rail sits beside the phone grid, with a horizontal strip on desktop. |
| MenuCard around 425–504 | Separate local images, availability, quantity, favourites, image fallback and full-card selection. |
| Menu state around 1097–1129 | Category and scroll are remembered within the tab. Sheet edits preserve vertical position. Closing order preferences restores unsaved selections. |
| Menu calls around 1154–1228 | The sample menu is bundled. Outlet configuration refreshes on return, on a same-browser save and periodically on the visible menu. A shared function evaluates serving hours in Asia/Kuala_Lumpur, including overnight windows. |
| Toppings around 1988 | Modifier data is already present in the local menu. Required counts, choices and prices are checked before ticket creation. |
| Reorder around 2070–2351 | Review current outlet, totals, unavailable lines and replacement of an existing basket. Recalculate prices and validate choices. Checkout retries keep the same ticket ID while the same draft stays in the open page. |
| UseVoucher.category-filter.tsx around 174–228 and 455–510 | Display eligibility reasons and refresh after changes to mode, subtotal, outlet and offers. Recheck the submitted menu revision and subtotal on the server. CMG implements percentage, minimum spend and delivery offers. EMP free-item, combo, campaign and account-specific rules require further mapping. |
| Back-office QR history | Resolve IDs independently of the display name. The office exports an SVG with a white quiet zone. Conflicting ID or table values are rejected. The sample IDs belong to CMG Order. |

## Recovered tRPC procedure names

The spelling and key casing follow the clients. Route names here describe tRPC procedures. The snapshots did not establish HTTP endpoint URLs.

| Procedure | Input keys and conventions | Source |
| --- | --- | --- |
| get.getAllCateogories | storeid, lang EN, orderType EATIN or PICKUP, storeBrand, orderDateTime | Menu 1154, voucher 175 |
| get.getMenuTimeControlProducts | storeBrand, orderType EATIN or PICKUP | Menu 1169, voucher 185 |
| get.getRecentOrder | accountID, brandId | Menu 1181 |
| get.getStoresNew | storeBrand | Menu 1192 |
| get.getProductTopping | productID, storeID, orderType, storeBrand, toppingDateTime | Menu 1988 |
| post.getReorder | sessionID, storeId, orderDateTime in ISO format | Menu 2344 |
| post.getStoreVouchers | accountId, storeId, orderType eatin or pickup, subtotal, grandTotal, brandId, lang en, cartItems | Voucher 192 |
| post.selectVoucher | accountId, storeId, voucherDetailsId, menuItems, subtotal, actualDeliveryFee, actualDistance, orderDate, isBuyOneGetOne | Voucher 465 |

Voucher discovery excludes blocked lines. Each line includes menuCode, categoryId as a string, price, toppingPrice and quantity. The selection call uses a separate voucherMenuItems helper, whose implementation was unavailable. The draft builder accepts the caller's mapped menu items. The reviewed code only maps dine-in and pickup. The builders reject an unverified delivery code.

## Integration work still open

Confirm the brand and store ID mapping against an authorised outlet list. Confirm time zones, order types, product and category identifiers, taxes, tier pricing, cart line semantics, campaign and voucher combinations against the router types. The sample menu is separate from EMP. Account sessions, live checkout, POS, payments, refunds and delivery dispatch require the corresponding services. Keep the demo server local until staff roles and durable order handling are in place.

