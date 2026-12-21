"""The readable IDs a Demo Tenant's refs get, as Genie POS would send them: one rule across the suite, so the CDP's
`pos_orders` and the Dashboard's genie raw give one POS one ID.

A copy of the tenant-generator core's `GenieIds` (tools/tenant-generator/core/src/Format/GenieIds.php), which the
CDP's DemoTenantSeeder and both apps' `demo-tenant:check` use. tests/test_genie_source.py pins it to the same examples.
"""

from __future__ import annotations

import re

_PRINTABLE_ASCII = re.compile(r"[\x20-\x7e]*")


def outlet_id(name: str) -> str:
    """An outlet's ID: its name in upper kebab case, `Kopi Lane Taman Tun Dr Ismail` giving
    `KOPI-LANE-TAMAN-TUN-DR-ISMAIL` (Laravel's `Str::upper(Str::slug($name))` for an ASCII name).

    Raises ValueError for a name that is not printable ASCII, or that has no letter or digit, as GenieIds does: it is
    refused rather than transliterated, so no app or loader can disagree on it.
    """
    if not _PRINTABLE_ASCII.fullmatch(name):
        raise ValueError(f"Outlet name {name!r} is not printable ASCII, so it has no outlet ID")
    # As Str::slug: underscores are separators, '@' is the word 'at', anything else not a letter, digit, hyphen or
    # space is dropped, and each run of hyphens and spaces becomes one hyphen.
    slug = name.lower().replace("_", "-").replace("@", "-at-")
    slug = re.sub(r"[^a-z0-9\-\s]+", "", slug)
    slug = re.sub(r"[\-\s]+", "-", slug).strip("-")
    if not slug:
        raise ValueError(f"Outlet name {name!r} has no letter or digit, so it has no outlet ID")
    return slug.upper()


def item_id(item_ref: str) -> str:
    """A menu item's ID: `itm-nasi-lemak-ayam` gives `NASI-LEMAK-AYAM`."""
    return _after(item_ref, "itm-").upper()


def category_id(category_ref: str) -> str:
    """A menu category's ID: `cat-mains` gives `MAINS`."""
    return _after(category_ref, "cat-").upper()


def pos_order_id(order_ref: str) -> str:
    """A POS order's ID: its order_ref, unchanged."""
    return order_ref


def _after(ref: str, prefix: str) -> str:
    """`ref` after the first `prefix` in it, or `ref` whole without one (as Str::after)."""
    at = ref.find(prefix)
    return ref if at == -1 else ref[at + len(prefix) :]
