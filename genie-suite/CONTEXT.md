# Beely

The terms every product in the suite shares. Each product's own terms are in its glossary; [CONTEXT-MAP.md](CONTEXT-MAP.md) lists them and how the products relate.

## Language

### The suite

**Beely**:
The suite's brand: the name customers and staff see on its products (the Back Office, the Dashboard, the Customer Data Platform) and on Ask Beely.
_Avoid_: Genie (as the product's name), Genie Suite

**Genie**:
The company that builds and sells Beely, held in the suite as the Operator Tenant. Code and infrastructure keep the name (`genie-suite`, `genie-auth`).
_Avoid_: Beely (when you mean the company)

### Tenants

**Tenant**:
The organisation that subscribes to the products, and the one a staff user works in; shown by name in the app chrome. A Tenant trades under one brand: its brand name is what customers see, its company name is on receipts and invoices. A group with two brands is two Tenants, with separate Staff and separate Members.
_Avoid_: Brand, merchant, company, organisation

**Outlet**:
One place where a Tenant trades, such as a restaurant or a kiosk.
_Avoid_: store, branch, shop

**Staff**:
A Tenant's people who sign in to its products; one of them is a staff user.
_Avoid_: operator (the Operator Tenant is Genie itself), merchant

**Operator Tenant**:
Genie itself, held as a Tenant (Keycloak Organization `genie`). Only its users can be Genie admins.
_Avoid_: super-tenant, root tenant

### Staff identity

**Back Office**:
The staff's home in the suite: a Tenant's setup, its Outlets' settings and the Mini Program's, and where staff open the other products. It will own Tenants, staff, Roles and Entitlements once it signs in through Keycloak (ADR-047); until then Genie keeps them in Keycloak. Its code is `apps/backoffice`, copied from genie-backoffice.
_Avoid_: Tenant Portal (removed, ADR-047), portal, admin panel, control plane

**Plan**:
What a Tenant subscribes to: a pricing tier that grants a set of Entitlements.
_Avoid_: package, tier (without qualifier), subscription (when you mean what it grants)

**Entitlement**:
A product a Tenant's Plan gives it (`dashboard`, `cdp`, `mobile_app`, `pos`). Opening a staff product needs the Entitlement and one of the product's Roles. `mobile_app` is not a staff app: it lets the Tenant's mobile app call the CDP, and the CDP's staff issue Vouchers and Rewards. `pos` has no Roles either: the POS's staff sign in on its devices with a PIN, and the POS backend serves only a Tenant with it.
_Avoid_: licence, plan (a Plan grants Entitlements), feature flag

**Role**:
A fixed bundle of Permissions within one product, from the shared catalogue in `genie-auth` (e.g. CDP Marketer). Keycloak carries it as a client role of that product's client.
_Avoid_: group, user type, Keycloak realm role

**Permission**:
One thing a staff user may do (e.g. export Members). Apps check Permissions, never Role names.
_Avoid_: scope, privilege

**Genie admin** / **Tenant admin**:
Who manages staff: a Genie admin manages Tenants and every Tenant's staff; a Tenant admin manages their own Tenant's staff. Today a Genie admin does it in Keycloak's console; both become Back Office Roles once it signs in through Keycloak (ADR-047).
_Avoid_: superuser, owner (a person, not a Role)
