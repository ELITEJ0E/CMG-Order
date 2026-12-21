# ANA-001 Business analytics

Business analytics is the signed-in dashboard of sales, outlets, operations, and menu results. Each domain page has its own top-bar title and a stable KPI or panel label.

## Sub-features

- `ana-001-home` shows My Dashboard and the Total Sales KPI.
- `ana-001-performance` shows Performance, the Sales Performance tab, and Net sales.
- `ana-001-sales` shows Sales, the Overview tab, and Total sales.
- `ana-001-operations` shows Operations, the Overview tab, and Order fulfilment rate.
- `ana-001-menu` shows Menu, the Overview tab, and Top Seller by Hour.

## How to get to it (user POV)

- Open `/` while signed in, or choose `My Dashboard` in the sidebar.
- Choose `Performance`, or open `/performance`.
- Choose `Sales`, or open `/sales`.
- Choose `Operations`, or open `/operations`.
- Choose `Menu`, or open `/menu`.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.
- Leave outlet, channel, order-type, and period filters on the values the page loaded with.

- **Home.** Choose `My Dashboard`. Run `browser_click` on the link named `My Dashboard`, then `browser_wait_for` with `text` `Total Sales`. The `h1.midfi-top-title` reads `My Dashboard`.
- **Performance.** Choose `Performance`. Run `browser_click` on the link named `Performance`, then `browser_wait_for` with `text` `Net sales`. The `h1` reads `Performance` and a tab named `Sales Performance` is selected.
- **Sales.** Choose `Sales`. Run `browser_click` on the link named `Sales`, then `browser_wait_for` with `text` `Total sales`. The `h1` reads `Sales` and a tab named `Overview` is selected.
- **Operations.** Choose `Operations`. Run `browser_click` on the link named `Operations`, then `browser_wait_for` with `text` `Order fulfilment rate`. The `h1` reads `Operations` and a tab named `Overview` is selected.
- **Menu.** Choose `Menu`. Run `browser_click` on the link named `Menu`, then `browser_wait_for` with `text` `Top Seller by Hour`. The `h1` reads `Menu` and a tab named `Overview` is selected.
- **Proof.** Capture each page after its wait. Run `browser_snapshot` and `browser_take_screenshot` with `scale` `css` and `fullPage` true, using these filenames:
  - `.cursor/skills/verify-genie/artifacts/ana-001/home.aria.txt` and `home.png` show `My Dashboard` and `Total Sales`.
  - `.cursor/skills/verify-genie/artifacts/ana-001/performance.aria.txt` and `performance.png` show `Performance` and `Net sales`.
  - `.cursor/skills/verify-genie/artifacts/ana-001/sales.aria.txt` and `sales.png` show `Sales` and `Total sales`.
  - `.cursor/skills/verify-genie/artifacts/ana-001/operations.aria.txt` and `operations.png` show `Operations` and `Order fulfilment rate`.
  - `.cursor/skills/verify-genie/artifacts/ana-001/menu.aria.txt` and `menu.png` show `Menu` and `Top Seller by Hour`.

## Gotchas

- Assert the label named for that page. `Total Sales` is the home KPI. `Total sales` is the Sales page KPI. Do not assert a currency or count.
- Outlet detail (`/outlet`) and menu catalogue (`/menu/categories`) reuse the Performance and Menu titles. They are not this proof.
- A collapsed sidebar hides the link text. Use `Expand sidebar` before clicking a named link.
- Laravel Debugbar draws over the lower half of the page. Read the `h1` and the named label above that bar.
