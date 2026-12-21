# Beely: product direction

> **Status:** draft, written from the repo on 2026-11-27. The user has not confirmed it yet. Delete this line once they have.

This file says what Beely is for and what matters now. Plans, ADRs and glossaries follow it. When the direction changes, edit this file first, then bring the docs that no longer match into line.

This file holds direction only. Build status is not kept here, terms are in its `CONTEXT.md`, and decisions are in `docs/adr/`. Link to them here; don't copy them.

## What Beely is

Genie's suite of products for restaurant groups. Terms are in the [root glossary](../CONTEXT.md). Each product is sold on its own, and together they work as one product: staff sign in once, find every product their Tenant has in the same place, and never notice where one app ends and the next begins. The Back Office is their home ([ADR-047](adr/047-the-back-office-is-the-staffs-home.md)). POS data comes in through the data pipeline, and each product reads its own warehouse.

## Who it is for

- **Tenants:** restaurant businesses, one brand each, that run our POS or another system (today: MK on EIOS and MP API, Hungry House on HH). A group with two brands is two Tenants.
- **Staff:** a Tenant's people who sign in to the products, with Roles set in Keycloak until the Back Office manages them (ADR-047). What a Tenant can open comes from its Plan.
- **Members:** a Tenant's customers, reached through the CDP's loyalty, Vouchers, Campaigns, Referrals and Banners, the Mini Program and the Tenant's mobile app.

## How it is sold and run

- **SaaS:** Genie hosts it. Genie creates the Tenant and its people in Keycloak; staff sign in through Keycloak.
- **Self-hosted:** the Dashboard on the Tenant's own site (the CDP is SaaS only). Their site admin creates the people.
- **Installed products are configuration.** A CDP-only install runs without the Dashboard.

## Products

| Product | What it does | Stage |
|---|---|---|
| Dashboard | Analytics: sales, margin, outlets, menu, members. Ask Beely chat and Today's Brief, answered by the external AI Engine | Live, hi-fi v1.2 |
| Customer Data Platform (CDP) | Members, consent, Segments, Campaigns, Automations, Vouchers, loyalty, Referrals, Banners; the Customer API serves POS, the Mini Program Backend and the Mobile App Backend. Sold only to POS Tenants | Live; UI rebuilt to hi-fi v1.0 (groups A–D merged), the rest in its plan |
| POS | The counter's till: an Android app on the outlet's tablets that sells with the network down, and its backend (orders, payments, the menu as sold, tax invoices) | In this repo (`apps/pos`, `apps/pos-terminal`) ([ADR-051](adr/051-the-pos-is-built-in-genie-suite.md)); backend and app built to the prototype, in its plan |
| Mini Program | A Tenant's H5 ordering page and Wallet loyalty card | Proof of concept |
| Back Office | The staff's home: the Tenant's setup, Outlets and the Mini Program; later Tenants, staff and Roles | In this repo (`apps/backoffice`, `apps/backoffice-api`) |

## Now

Not ranked yet; the user ranks them.

- **One seamless suite:** one sign-in, one shell and one look across the Back Office, the Dashboard and the CDP, on staging first. The suite's side goes first; the Back Office's waits on the mini-program team.

- **POS to a first outlet:** the app and backend are built to the hi-fi prototype v0.8 (plan: `docs/plans/pos/plan.md`). Left: the tablet hardware, the card and QR acquirer, MyInvois, and the Back Office taking over the POS's menu, Outlets and staff.
- **Data pipeline split:** the dbt split, database roles, the runner and rebuild on deploy are built on its branch; left are named warehouses and placement, then the records.
- **CDP prototype v1.1:** the Campaign module (parked through v1.0) to the designers' prototype v1.1 of 28 Nov, then v1.1's changes to the pages already built, on the design system shared with the Dashboard.
- **Deployment user provisioning:** a self-hosted site admin adds Staff without a database edit. On SaaS, Genie does it in Keycloak until the Back Office does (ADR-047).

## Rules that hold across products

- **Each product owns its data.** No product reads a table another one builds.
- **Personal data stays in the CDP's own database.** Other products see Members through the CDP, not by copying them.
- **Designer files set the look.** Where a build departs from them on purpose, the product records it (in its `deviations.md`).

## Not doing

- Before-and-after timings for the pipeline split.
- The CDP's midfi divergences: archived, no longer apply.

## Open questions

- **Public sign-up:** deployment user provisioning says visitors can't sign up; the Back Office hi-fi shows sign-up with a plan.
