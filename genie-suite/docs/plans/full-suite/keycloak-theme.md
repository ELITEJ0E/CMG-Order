# Keycloak's sign-in pages in Beely's design

**Status:** Waiting for the design, 2026-12-14. The user decided to keep Keycloak (not Laravel Passport) and give its pages Beely's look. A designer's sign-in screen is coming. Until the user adds it, staff see Keycloak's default theme, and nothing here is built.



## Today

- Keycloak 26.7.5 (`infra/docker/docker-compose.dev.yml`), realm `genie` (`infra/keycloak/realm-genie.json`).
- The realm sets no `loginTheme` or `emailTheme`, so every page and email is Keycloak's own.
- The realm's languages are `en`, `ms` and `zh-CN`. Password reset is on; self-registration is off; Organizations are on.
- The Dashboard's local sign-in (`apps/dashboard/resources/js/pages/auth/Login.vue`) is built from `@genie/ui`. Until the design arrives, it is the closest thing to Beely's sign-in.

## The approach

A theme of Beely's own, named `beely`, for the login pages and the emails.

- **Built from the suite's sources, not copied by hand:**
  - CSS compiled from `@genie/ui`'s theme;
  - the Urbanist font from `@genie/ui`'s fonts;
  - messages for EN, MS and ZH generated from `@genie/i18n`.

  The pages then match the apps, and change when they do.
- **Templates:** Keycloak's FreeMarker templates, overriding only the pages staff see. Keycloak's own templates cover the rest.
- **Where it lives:** `infra/keycloak/themes/beely/`, mounted at `/opt/keycloak/themes/beely` in dev and on staging. The realm sets `loginTheme` and `emailTheme` to `beely`. Dev turns off Keycloak's theme cache so that edits show on reload.
- **Not chosen:**
  - restyling Keycloak's theme with CSS alone (it keeps Keycloak's layout);
  - Keycloakify (it brings React into a Vue suite).

## The pages

| Page | When staff see it |
|---|---|
| Sign in | Opening any app |
| Forgot password, and the email it sends | From the sign-in page |
| Set a password | Invited by the Back Office, or a first sign-in |
| Link expired, and errors | An old email link; a disabled account |
| Sign out | Signing out of any app |
| Two-factor | Later, when it is turned on |
| Emails: invitation, password reset, email check | Sent by Keycloak |

Keycloak's account console stays unused: a staff member's profile belongs in the Back Office.

## Slices

| Slice | What | Done when |
|---|---|---|
| K1 | **The theme's frame:** the folder, the mount, the realm setting, and the build that compiles CSS and messages from `@genie/ui` and `@genie/i18n` | Keycloak loads `beely`, and its pages carry Beely's font and colours |
| K2 | **The pages,** to the designer's screens | Each page matches its screen at desktop and phone widths, in EN, MS and ZH; `sso_smoke.py` passes |
| K3 | **The emails** | Each email renders in Mailpit in the three languages |
| K4 | **Staging** | The staging realm uses `beely`, at the names from [`seamless-suite.md`](./seamless-suite.md) S2 |

K1 can start before the design arrives; K2 to K4 wait for it.

## Decisions

### 1. Whose brand the sign-in page shows

- **Decision:** Beely on every sign-in, or the Tenant's own logo once Keycloak knows who is signing in.
- **Options:**
  1. **Beely everywhere.** One page, the same for every Tenant.
  2. **The Tenant's logo.** Staff type their email first, Keycloak finds the Tenant's Organization, then shows its logo on the password step. It costs a two-step sign-in, plus the Organization's logo held in Keycloak (set by the Back Office).
- **Recommendation:** none yet; the designer's screen may answer it.
- **If you don't answer:** K1 goes ahead; K2 waits.

## Log
