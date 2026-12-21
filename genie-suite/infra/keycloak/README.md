# Keycloak (dev)

Staff sign-in for the Dashboard and the CDP (ADR-021), and the service clients and Tenant directory the CDP and the POS backend use. Dev only: `start-dev` over HTTP. Data lives in the `keycloak` database of `genie-postgres`, so it survives restarts and container recreates.

```sh
docker compose -f infra/docker/docker-compose.dev.yml up -d keycloak    # also starts Mailpit; Keycloak on http://localhost:8180 (admin / admin)
```

Realm `genie` is imported from `realm-genie.json` only when it does not exist yet. To start again from the file, drop the database and recreate the container:

```sh
docker compose -f infra/docker/docker-compose.dev.yml stop keycloak
docker exec genie-postgres psql -U postgres -c 'DROP DATABASE keycloak'
docker compose -f infra/docker/docker-compose.dev.yml up -d keycloak
```

A client added to `realm-genie.json` after the realm was imported does not reach Keycloak by itself. `python3 infra/keycloak/ensure_clients.py` creates the clients the realm is missing, with their service accounts' roles. Of an existing client, it only adds the redirect URIs, web origins and attributes in the file that it lacks. Of an existing Organization, it only adds the entitlements in the file that it lacks, never removing one. `bin/setup` runs it.

Re-importing gives every user a new subject. Apps refuse an email that is already linked to a different subject. After a re-import:
- Delete the Dashboard's SSO users: `users` rows with an `idp_subject` in the `genie` schema.
- Reset the CDP: `composer run migrate-fresh` in `apps/cdp`. Its users are only copies made at sign-in.

## Realm

| | |
|---|---|
| Clients | <ul><li>`dashboard` (:8000) and `cdp` (:8002) sign users in with the code flow and PKCE S256.</li><li>`cdp` also accepts the CDP's UI test server (:8012, `pnpm test:ui` in `apps/cdp`).</li><li>Both clients map Organization attributes into the `genie_organization` claim.</li><li>Each has a back-channel logout URL on `host.docker.internal`.</li><li>`cdp-admin` is the CDP's service account for the Admin API. Its only role is `view-organizations`: the CDP reads a Tenant's Organization (name, entitlements) when POS calls it. `query-organizations` alone finds no Organizations.</li><li>`genie-pos` is the POS backend. It gets access tokens by the client credentials grant (secret `dev-genie-pos-secret`), and an audience mapper adds `cdp-api` to them. The CDP's POS API accepts only those tokens.</li><li>`genie-mini-program` is the mini program's backend, set up the same way (secret `dev-genie-mini-program-secret`).</li><li>`genie-mobile-app` is the mobile app's backend, set up the same way (secret `dev-genie-mobile-app-secret`). The CDP's consumer API accepts only these two clients' tokens; only the mobile app may use its Vouchers endpoints.</li><li>The three service clients list `http://localhost:8002` in their web origins, so the CDP's API docs pages can fetch their tokens from the browser (Authorize). Their tokens last an hour (`access.token.lifespan`), so testing from those pages rarely needs Authorize again; staging keeps Keycloak's 5 minutes.</li><li>`pos-admin` is the POS backend's service account for the Admin API, set up as `cdp-admin` is (secret `dev-pos-admin-secret`, `view-organizations` only): the POS reads a Tenant's Organization to check it has the `pos` entitlement.</li><li>`backoffice` is the Back Office calling the POS's admin API (`/api/admin/v1`) by the client credentials grant (secret `dev-backoffice-secret`). An audience mapper adds `pos-api` to its tokens, the only audience the POS takes. It lists `http://localhost:8004` in its web origins for the POS's admin API docs page, and its tokens last an hour, as above.</li><li>`data-pipeline` is the data pipeline reading the POS's pipeline API (`/api/pipeline/v1`: outlets, the menu, orders and refunds, read only), set up as `backoffice` is (secret `dev-data-pipeline-secret`, audience `pos-api`, `http://localhost:8004` in its web origins for that API's docs page, hour-long tokens). One client for every Tenant: each request names its Tenant in `Genie-Tenant-Id`. Each POS API takes only its own client, so a `backoffice` token cannot read the pipeline API, nor a `data-pipeline` token the admin API.</li></ul> |
| Client roles | The catalogue in `genie-auth` (`Genie\Auth\Access\Role`):<ul><li>`dashboard`: `admin`, `viewer`</li><li>`cdp`: `admin`, `marketer`, `support`, `analyst`</li></ul> |
| Organizations | One per Tenant. Attributes: `tenant_id`, `tenant_name`, `entitlements`. `genie` (Tenant 1000) is the Operator Tenant, with no users yet. `tenant-9001`, "Kopi Lane (#9001)", and `tenant-9003`, "Hungry House (#9003)", are the Demo Tenants' (`demo-tenants.yaml`: `kopitiam`, `hungry-house`), named by the realm's convention for a Tenant's Organization, `Name (#id)`, which keeps two Tenants of the same name apart. |
| Email | SMTP goes to Mailpit; read the inbox at http://localhost:8025. |

### Dev users

Every dev user's password is `password`.

| User | Tenant | Roles |
|---|---|---|
| `owner@genie.test` | Hungry House (3): `dashboard`, `cdp`, `mobile_app`, `pos` | `dashboard/admin`, `cdp/admin` |
| `analyst@spaceburger.test` | Space Burger (2): `cdp` only | `cdp/analyst`. The Dashboard refuses this user. |
| `demo-kopitiam@genie.test` | Kopi Lane (9001), the kopitiam Demo Tenant: `dashboard`, `cdp`, `mobile_app` | `dashboard/admin`, `cdp/admin` |
| `demo-hungry-house@genie.test` | Hungry House (9003), the hungry-house Demo Tenant, not the real one (3): `dashboard`, `cdp`, `mobile_app` | `dashboard/admin`, `cdp/admin` |

A Demo login added to the file after the realm was imported doesn't reach Keycloak by itself, and `bin/demo-tenant up` reports it missing. `bin/demo-tenant login <name>` adds what is missing of it to the running Keycloak (`demo_login.py`): the user, its roles, its Tenant's Organization and the membership. It changes nothing that exists, so no user gets a new subject. Don't re-import the realm for it.

Keycloak is the record for Tenants, staff, Roles and Entitlements until the Back Office (genie-backoffice) takes them over (ADR-047). Until then a Genie admin adds them in the admin console (http://localhost:8180, realm `genie`):
- **A Tenant:** Organizations > Create organization, named `Name (#id)`, with the attributes `tenant_id` (chosen by hand, unique, never reused), `tenant_name` and `entitlements` (one value per Entitlement it has: `dashboard`, `cdp`, `mobile_app`, `pos`).
- **A staff user:** Users > Add user, with the email as the username. Then, in the Organization, Members > Add member. Then, on the user, Role mapping > Assign role > Client roles: the `dashboard` and `cdp` roles they need.
- **An invitation:** on the user's Credentials tab, send an email with the *Update Password* action. In dev it goes to Mailpit.

The apps copy the Tenant and the user at each sign-in, so nothing else needs seeding.

### Staging

Staging's realm is not imported from this file, so a client added here is added there by hand, in the admin console (realm `genie`), with a generated secret:
- **`pos-admin`:** Clients > Create client, OpenID Connect, Client authentication on, only Service accounts roles ticked. Then Service accounts roles > Assign role > `realm-management` `view-organizations`. Its secret is the POS's `KEYCLOAK_ADMIN_CLIENT_SECRET`.
- **`backoffice`:** the same, with no service account roles. Then Client scopes > `backoffice-dedicated` > Add mapper > By configuration > Audience, with Included Custom Audience `pos-api` and Add to access token on. Its secret goes to the Back Office. Leave `access.token.lifespan` at the realm's 5 minutes, and add web origins only for a docs page staging serves (the POS's are local only).
- **`data-pipeline`:** the same as `backoffice`, with its own `pos-api` audience mapper (Client scopes > `data-pipeline-dedicated`). Its secret goes to the pipeline runner's dlt secrets (`[sources.genie.pos]` `client_secret`).
- **The `pos` entitlement:** on each Tenant's Organization that has the POS, add `pos` to its `entitlements` attribute.

Sign-in is identity-first (a username page, then a password page) because Organizations are enabled.

## Smoke test

You need:
- Keycloak, with the master realm's `admin` / `admin` (the script adds and deletes a user through the Admin API).
- The Dashboard on :8000 with `GENIE_AUTH_MODE=sso`.
- The CDP on :8002, migrated: `composer run migrate` then `composer run dev` in `apps/cdp`. `bin/setup` creates its databases: `genie_cdp` and `genie_cdp_customer` (the Customer API's), and their `_testing` copies.

```sh
python3 infra/keycloak/sso_smoke.py   # SMOKE_DASHBOARD_URL / SMOKE_CDP_URL / SMOKE_KEYCLOAK_URL override the ports
```

The test covers:
- single sign-on from the Dashboard to the CDP;
- signing out of the Dashboard, which signs the CDP out by back-channel logout;
- a Tenant without the `dashboard` Entitlement refused by the Dashboard, and let into the CDP;
- a user added to Hungry House in Keycloak signing in with the Role they were given;
- the CDP refusing a user without a CDP role, and letting them in once a CDP role is granted in Keycloak;
- signing a user out in Keycloak (`POST /admin/realms/genie/users/{id}/logout`), which ends their sessions in both apps.

Each run deletes its user "smoke-‹run›@smoke.test" from Keycloak at the end. The apps keep their copies of it.

To run the Dashboard in SSO mode on another port:
- Add that port's redirect URIs to the `dashboard` client, and point its back-channel logout URL at that port (Admin API or console).
- Run the PHP server with at least 2 workers (`PHP_CLI_SERVER_WORKERS`). Keycloak calls the apps back during a logout, and a single-worker server would deadlock.
