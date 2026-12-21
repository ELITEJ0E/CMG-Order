# POS

Genie's in-house POS: the Android app on each counter's tablet ([`apps/pos-terminal`](../pos-terminal/README.md)) and its backend (this app). The terms the whole suite shares (Tenant, Outlet, Staff, Back Office, Plan, Entitlement, Role, Permission) are in the [root glossary](../../CONTEXT.md). Plan: [`docs/plans/pos/plan.md`](../../docs/plans/pos/plan.md).

## Where the POS is configured

The POS is configured in two places (the user, 2026-12-10):

- **The Back Office** is where a Tenant configures its POS, for example its payment methods, and its taxes and charges (SST, service charge). The prototype points two more things there: PIN resets ("PINs are reset in Back Office") and GrabFood and Foodpanda stock ("managed in Back Office").
- **The app's own settings** are the few the tablet shows (Hi-Fi Prototype v0.8, Cash & Setup): Devices (receipt and kitchen printers, card terminal, cash drawer, barcode scanner, customer screen), and Counter & modes (menu sync, counter assignment, language, change PIN).

A setting the tablet doesn't show belongs to the Back Office. Until the Back Office is built, the POS backend holds these settings, as it holds the menu, outlets and staff ([plan](../../docs/plans/pos/plan.md), call C2), and each device gets them with the catalogue (`GET /catalog`).

## Language

**Device**:
A counter's tablet running the POS app, paired once with a one-time code from the Back Office. It sells from its own copy of the Outlet's catalogue and sends what it did as commands ([ADR-050](../../docs/adr/050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md)).
_Avoid_: terminal (the API's name for the same thing, not a word staff use), till

**Counter**:
A place in an Outlet where orders are taken. It has at most one active Device.
_Avoid_: register, station (a station is a kitchen's)

**Catalogue**:
What a Device sells from: the Outlet's menu, modifiers, prices, availability, floor plan, settings and staff, with a version it checks for change.
_Avoid_: menu (the menu is one part of it)

**Business day**:
The date an Outlet's sales, payments and drawers are filed under, opened and closed at the counter. A sale made after midnight belongs to the day still open.
_Avoid_: trading day, shift

**Command**:
One change a Device made, sent to the server in order and answered once: accepted, rejected, or a duplicate of one already answered.
_Avoid_: event (an event is what the POS sends the CDP), transaction

**Training mode**:
A Device's practice orders, which stay on the tablet and never reach the server; the server keeps only who trained and when.
_Avoid_: demo mode, test mode

**Tax invoice**:
The e-invoice for an order, issued through MyInvois, with the server's own number (`INV-YYYY-nnnnn`).
_Avoid_: receipt (the customer's receipt is another document)
