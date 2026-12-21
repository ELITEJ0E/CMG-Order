# CMG Order 2.0

A local demo of three brands, six outlets, 18 dishes, a customer app, kitchen board and back office. Payments and contact details are simulated. Use sample customer data.

## Open the demo

Extract the whole ZIP. Use Node.js 22.12 or newer.

- **Windows** · Double-click **Start-CMG.cmd**. Keep the terminal open. The browser opens the customer and staff views together.
- **Any platform** · Run **npm run demo** from the extracted folder and open [the demo](http://127.0.0.1:4173/demo/). The compiled files are included, so this route needs no package installation.
- Use the staff code printed by the server for both the kitchen and back office. The code changes when the server restarts unless CMG_KITCHEN_PIN is set. Press Ctrl+C in the terminal to stop.

| Screen | Local route |
| --- | --- |
| Phone beside kitchen or office | [/demo/](http://127.0.0.1:4173/demo/) |
| Customer menu | [/](http://127.0.0.1:4173/) |
| Yitcha using the CMG link format | [Table 8](http://127.0.0.1:4173/menu/?storeID=yitcha-kd&storeName=Kota+Damansara&tableNo=8) |
| Original FeedMe alias | [Table 8](http://127.0.0.1:4173/menu/?outlet=5ff695dec9468a001b7084ae&table=8) |
| Firebird voice demo | [Firebird](http://127.0.0.1:4173/menu/?storeID=firebird-pj&tableNo=8) |
| Staff queue | [/kitchen/](http://127.0.0.1:4173/kitchen/) |
| Outlet controls | [/office/](http://127.0.0.1:4173/office/) |

## Walkthrough

1. Select a dish in the phone view. Choose the required options and add a note. Add a second portion. View vouchers and apply CMG10 or WELCOME5 if eligible.
2. Place a demo order. Accept the ticket on the kitchen board, start preparation, mark ready and complete it. Follow the status on the customer side. My orders shows history and the reorder preview.
3. Switch to Back office. Select the same outlet, change a price, pause an item, set serving hours or change the available order methods. Save and compare the menu. A second editor with an old revision must reload before saving.
4. Set a table number. Open its generated menu link or save the SVG. Loopback links work on the same machine. A phone needs a reachable host. Use HTTPS for live camera and microphone access. Number entry and typed orders work without either.
5. In Firebird, tap the microphone and say or type “two chicken burgers with cheese”. Review suggested choices before adding. Matching uses a small English vocabulary scoped to the active brand. Speech recognition may use the browser provider. The app does not store audio.

## Source and build

Run **npm ci** followed by **npm start** for development. **npm run build** checks the TypeScript files and bundles the web app. The Node server uses built-in modules. Opening HTML directly or serving dist alone omits the staff and order APIs.

- src/menu.ts, src/main.js and src/ordering.css implement the customer experience.
- src/data.js, src/catalog.js and src/store.js define sample menus, outlet controls, prices and browser state.
- src/office.ts and src/emp.ts handle outlet changes, QR generation and the EMP request reference.
- scripts/kitchen-api.mjs handles catalogue, staff access, order submission and status. src/kitchen.js renders the board.
- EMP-REFERENCE.md separates recovered client details from the new demo API. REVERSE-ENGINEERING.md preserves the earlier reference review.

## Connect a Genie environment

The [Genie Suite source](genie-suite/README.md) includes the CDP, Back Office, Back Office API, POS, and mini program proof of concept. This snapshot is from Genie Suite commit `aa7608e6`, with private staging addresses replaced by documentation addresses and upstream Git history omitted. CMG-Order talks to the Back Office API. Its backend configures the CDP service credentials and links each Business to its CDP Tenant. Follow [the suite setup](genie-suite/README.md) and [CDP integration runbook](genie-suite/docs/plans/full-suite/mp-cdp-deployment.md) for those services. The Back Office and its API have their own database and migrations, so run them separately from the CDP.

Set the API base and map each CMG outlet ID to an existing published Genie Business slug and store code. For example, replace `your-business` and `YOUR-STORE` below with a Business and store you have set up in Genie.

```powershell
$env:CMG_BACKOFFICE_API_URL = 'http://127.0.0.1:8001/api/v1'
$env:CMG_BACKOFFICE_PORTAL_URL = 'http://127.0.0.1:8002'
$env:CMG_GENIE_OUTLETS = '{"nasi-kandar-express-bukit-bintang":{"business":"your-business","store":"YOUR-STORE"}}'
npm start
```

With an outlet mapping, CMG-Order loads Genie's published menu and sends checkout quotes and orders to the Back Office API. CDP-enabled Businesses get phone verification, a live points balance, and points redemption where the quote offers it. Pay at counter is available when the store enables it. On a Genie development or staging backend configured with `ORDERS_DUMMY_PAYMENT=true`, set `CMG_GENIE_DUMMY_PAYMENT=1` to show the simulated online payment channels. The connected confirmation uses Genie's order number and paid status. The current Genie storefront API provides no customer kitchen progress or scheduled pickup endpoint. The standalone demo retains those local flows.

For a new local Back Office database, run [the CMG sample seeder](scripts/seed-genie-storefront.php) from the migrated Back Office API app directory. It creates `cmg-nasi-kandar-demo` and store `CMG-BUKIT-BINTANG`. Use those values in the outlet mapping above. For the Docker-based Back Office stack, pipe the seeder into the API container's PHP process from PowerShell:

```powershell
Get-Content scripts/seed-genie-storefront.php -Raw | docker exec -i backoffice-local-api-1 php
```

You can also put the storefront settings in a local `.env.local` file before running `npm start`.

The default customer menu uses Nasi Kandar Express, Bukit Bintang, from the Beely reference. The same reference menu is available under its Kopi Hana and Kari House personas.

The included Node server can read the public, published mini theme from Back Office. Configure the API base with its version prefix and the Portal base for uploaded logos. Use a JSON mapping when a demo brand ID differs from the business slug in Back Office.

```powershell
$env:CMG_BACKOFFICE_API_URL = 'http://127.0.0.1:8001/api/v1'
$env:CMG_BACKOFFICE_PORTAL_URL = 'http://127.0.0.1:8002'
$env:CMG_BACKOFFICE_BUSINESSES = '{"nasi-kandar-express":"your-business-slug"}'
npm start
```

The browser requests `/api/storefront/themes/<brand-id>`. The server reads `data.mini_theme` from `GET /businesses/<slug>`. It applies the published palette and logo, with Beely contrast rules and local defaults for settings the current API does not publish. A static deployment or an unavailable Back Office uses the reference snapshots from `assets/ordering-themes.json`. The local checkout sends demo orders to the included Node server and displays a printable order summary.

The browser retains guest details, favourites, rewards and receipts. Takeaway and delivery use the outlet’s operating hours and preparation buffer for order-ahead times. The mock payment places an order in the local kitchen queue. Its order URL resumes tracking in the browser that placed the order, using the saved order ID and access token. The token stays outside the URL. The local server stores settings under .cmg/settings.json. The kitchen queue is in memory and resets on restart. There is one demo staff code across all outlets. The sample QR is an outlet selector and does not prove physical presence. Payments, real EMP authentication, POS and delivery dispatch are disconnected. The photos are generated illustrations. Use brand-approved menus and photography before commercial use.

