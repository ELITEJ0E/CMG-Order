> Historical review of the original demo. For the current local kitchen and back office see README.md and EMP-REFERENCE.md.

# Ordering reference review and CMG Order design notes

## Reference flow reviewed

The supplied public FeedMe link opened the Yitcha Kaw Kaw Kopitiam ordering menu for Kota Damansara at table 8. The page provides the restaurant identity, menu discovery, search, categories, order-method selection, table and guest context, profile/sign-in entry points, and bottom navigation for Home, Menu, Order, and Profile.

The loaded bilingual menu groups dishes by category and displays product codes, names, prices, descriptions, and availability. A product can have required selections, optional add-ons, notes, and quantity before it is added to the cart. The order-method sheet exposes dine-in by QR and pickup. The supplied URL's outlet ID and table number informed the demo deep link. No authenticated flow, payment, or placed order was accessed.

FeedMe's public app and product pages describe a broader restaurant platform with QR ordering, POS connections, vouchers/loyalty, payments, delivery, table management, and kitchen display tooling. These broader platform capabilities are context, not claims that they were visible or verified in the supplied restaurant session.

## Product and UI decisions

CMG Order uses the observed order journey as a reference and extends it into a generic multi-brand demo. The app starts from the outlet/menu and keeps the outlet and table visible, then supports discovery, product customization, cart review, checkout, and order status. Three fictional brands demonstrate separate themes of food, categories, outlets, and modifier groups under the CMG red and white app shell.

Common mobile ordering usability guidance also informed visible category navigation, search, dietary/favourite filters, clear customization, fulfillment choice, editable cart, transparent totals, and repeat-order entry points. The implementation uses original markup, styling, and demo content. It does not copy FeedMe source, assets, or private behavior.

## Modules

- `src/data.js`: brand, outlet, product, modifier, coupon, and reward configuration
- `src/store.js`: URL context, local persistence, cart pricing, modifiers, discounts, rewards, and demo orders
- `src/main.js`: screens, rendering, menus, dialogs, event handlers, checkout, QR handling, and interaction logic
- `src/styles.css`: CMG design tokens, responsive layouts, cards, sheets, and checkout styling
- `scripts/build.mjs`: static build with root and `/menu` entry points
- `scripts/serve.mjs`: dependency-free local static server

## QR and outlet handling

The demo accepts an outlet ID and table in the URL, including `?outlet=5ff695dec9468a001b7084ae&table=8`. It maps the supplied FeedMe outlet ID to the sample Yitcha Kota Damansara outlet. The QR screen supports manual entry and browser camera scanning where `getUserMedia` and `BarcodeDetector` are available. Camera access starts only after the user activates the scan control. A production scanner should use a cross-browser scanning library or native app bridge, validate signed QR payloads, and resolve outlet/table data from a CMG service.

## Local demo versus production

The demo persists state in local storage and simulates checkout, rewards, and order tracking. No live payment, POS/KDS, account, inventory, delivery dispatch, receipt, or restaurant notification is connected. Sample item availability and fees are illustrative. Before accepting real orders, connect these modules to CMG-approved services, verify menu/price/tax rules and payment callbacks server-side, and implement identity, privacy, security, operational failure handling, and audit records. The demo checkout explicitly identifies itself as a simulation.
