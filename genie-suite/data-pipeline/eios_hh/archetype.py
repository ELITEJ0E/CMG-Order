"""Hungry House's catalogue and Archetype for the tenant generator, from its EIOS data (raw_hh_eios).

Pure module — no database I/O. scripts/hh_eios_archetype.py reads the warehouse and writes the two files this
module renders: tools/tenant-generator/core/resources/catalogues/hungry-house.yaml and archetypes/hungry-house.yaml.
The text is rendered by hand, not by a YAML dumper, so it reads like the generator's other bundled files.

The rules the files must pass are the generator's (tools/tenant-generator/core/src/Archetype): catalogue prices in
multiples of 10 sen, unique item slugs, mixes in whole percents summing to 1, the Archetype's menu counts naming the
catalogue's categories, the outlets' volumes averaging 1.
"""

from __future__ import annotations

import hashlib
import json
import re
from collections.abc import Iterable, Mapping, Sequence
from dataclasses import dataclass
from datetime import date
from decimal import ROUND_HALF_UP, Decimal

SCRIPT = "data-pipeline/scripts/hh_eios_archetype.py"
NAME = "hungry-house"

# Orders created before this day are measured: the stand-in's demo script wrote October 2026's
# (data-pipeline/docs/HH_EIOS_STANDIN.md), and September has none.
MEASURED_BEFORE = date(2026, 9, 1)

# Top-level EIOS categories that are not food or drink: the gift card is a stored-value sale, the rest merchandise.
LEFT_OUT_CATEGORIES = frozenset({"CAT_MERCHANDISE"})

# EIOS codes onto the generator's values. EIOS names MOBILE "Mini Program" (mst_channel), hence mini_program.
ORDER_TYPES: dict[str, str] = {"DINE_IN": "dine_in", "TAKEAWAY": "takeaway", "DELIVERY": "delivery"}
CHANNELS: dict[str, str] = {
    "POS": "pos",
    "QR": "qr",
    "KIOSK": "kiosk",
    "MOBILE": "mini_program",
    "GRABFOOD": "grabfood",
    "SHOPEEFOOD": "shopeefood",
    "FOODPANDA": "foodpanda",
}
DELIVERY_PLATFORMS = frozenset({"grabfood", "shopeefood", "foodpanda"})  # the generator takes these for delivery only
PAYMENTS: dict[str, str] = {"EWALLET": "ewallet", "CARD": "card", "CASH": "cash"}

# EIOS's store types: the name written (EIOS cuts one at 20 characters) and, by hand, how a type's stores sell against a
# mall store's. EIOS has no signal to copy: its types all sell alike, mock.
STORE_TYPES: dict[str, tuple[str, Decimal]] = {
    "Premium Flagship": ("Premium Flagship", Decimal("1.6")),
    "Airport Terminal": ("Airport Terminal", Decimal("1.5")),
    "Drive-Thru": ("Drive-Thru", Decimal("1.3")),
    "Transit Hub": ("Transit Hub", Decimal("1.2")),
    "Mall Inline": ("Mall Inline", Decimal("1.0")),
    "Tourist / Resort": ("Tourist / Resort", Decimal("1.0")),
    "Standalone Restauran": ("Standalone Restaurant", Decimal("0.9")),
    "Shoplot": ("Shoplot", Decimal("0.8")),
    "Food Court Kiosk": ("Food Court Kiosk", Decimal("0.7")),
    "Campus Outlet": ("Campus Outlet", Decimal("0.7")),
    "Office Tower": ("Office Tower", Decimal("0.6")),
    "Cloud Kitchen": ("Cloud Kitchen", Decimal("0.6")),
}
VOLUME_SPREAD_PERCENT = 15  # stores of one type differ by up to this much either way

# The user's answers, and figures by hand where EIOS's are mock.
ORDERS_A_DAY_PER_OUTLET = 128  # the mean store's: about 10,000 a day over the 78
BRAND_NAME = "Hungry House"
CUSTOMERS = 40_000  # EIOS's 500 would each order about six times a day
# Of the orders not on a delivery platform, which name no customer in EIOS either. EIOS names one on 98% of them: mock.
CUSTOMER_ORDER_SHARE = Decimal("0.30")

# The generator's key order for each mix, as the bundled Archetypes write them.
ORDER_TYPE_KEYS = ("dine_in", "takeaway", "delivery")
CHANNEL_KEYS = ("pos", "mini_program", "app", "qr", "kiosk", "grabfood", "shopeefood", "foodpanda")
PAYMENT_KEYS = ("card", "ewallet", "cash")

TEN_SEN = Decimal("0.10")
SEN = Decimal("0.01")
COMMENT_COLUMN = 39  # where the bundled Archetypes' trailing comments start

_POSTCODE = re.compile(r"\d{5}", re.ASCII)
_PLAIN_SCALAR = re.compile(r"\w(?:[\w .&'()/+-]*[\w.)'])?")
_NUMBER = re.compile(r"[-+]?[\d._]+(?:e[-+]?\d+)?", re.IGNORECASE)
_TYPED_WORDS = frozenset({"true", "false", "null", "yes", "no", "on", "off", "y", "n"})


@dataclass(frozen=True)
class ItemRow:
    """One EIOS item, from mst_item, mst_item_content (en) and its top-level category, at its lowest price."""

    item_id: int
    name: str
    category_code: str  # the top-level category's mst_category.category_code
    category_name: str
    category_seq: int  # the top-level category's display_seq
    lowest_price: Decimal
    lines_sold: int = 0


@dataclass(frozen=True)
class MenuItem:
    item_id: int
    name: str
    price: Decimal  # major units, a multiple of 10 sen
    rounded_from: Decimal | None = None  # EIOS's price when it was not a multiple of 10 sen


@dataclass(frozen=True)
class Menu:
    categories: dict[str, list[MenuItem]]  # top-level category name → items, both in EIOS's display order
    left_out: list[ItemRow]

    @property
    def item_ids(self) -> list[int]:
        return [item.item_id for items in self.categories.values() for item in items]

    @property
    def size(self) -> int:
        return sum(len(items) for items in self.categories.values())


@dataclass(frozen=True)
class StoreRow:
    """One active EIOS store, from mst_store."""

    code: str
    name: str
    store_type: str  # as EIOS spells it: a key of STORE_TYPES
    city: str
    state: str


@dataclass(frozen=True)
class Outlet:
    """One store as the Archetype lists it."""

    code: str
    name: str
    store_type: str
    city: str
    state: str
    postcode: str
    volume: Decimal  # its orders against the mean store's


@dataclass(frozen=True)
class ServiceTypeCharges:
    """Mean service charge and tax over one EIOS service type's orders, as percents of taxable_amount."""

    orders: int
    service_charge_percent: Decimal
    tax_percent: Decimal


@dataclass(frozen=True)
class Measures:
    """What raw_hh_eios says, over the food orders: completed before MEASURED_BEFORE, with a line of a menu item."""

    loaded_on: date  # raw_hh_eios's latest ingested_at
    orders: int  # every order before MEASURED_BEFORE, voided too
    voided: int
    food_orders: int
    average_ticket: Decimal  # each food order's grand total × its menu lines' share of taxable_amount
    service_types: dict[str, int]  # EIOS service_type_id → food orders
    channels: dict[str, dict[str, int]]  # EIOS service_type_id → channel_id → food orders
    payments: dict[str, dict[str, int]]  # EIOS service_type_id → method_code → payment lines of food orders
    charges: dict[str, ServiceTypeCharges]  # EIOS service_type_id → its charges
    service_charge_rates: list[Decimal]  # mst_service_charge_profile.charge_rate, active
    tax_rates: list[Decimal]  # mst_tax_profile.tax_rate, active
    customers: int
    # For the summary only: how EIOS's figures compare with the generator's
    ticket_all_lines: Decimal = Decimal(0)  # mean grand_total of every completed order, gift cards included
    lines_per_order: Decimal = Decimal(0)  # menu lines a food order
    items_per_order: Decimal = Decimal(0)  # their quantities summed


@dataclass(frozen=True)
class Charges:
    service_charge_percent: int
    service_charge_order_types: list[str]
    tax_percent: int


# --- the catalogue -------------------------------------------------------------


def slug(name: str) -> str:
    """Catalogue::slug: "Café Latte" → "caf-latte", the stable part of an item_ref."""
    return re.sub(r"[^a-z0-9]+", "-", name.lower()).strip("-")


def to_ten_sen(price: Decimal) -> Decimal:
    return (price / TEN_SEN).quantize(Decimal(1), rounding=ROUND_HALF_UP) * TEN_SEN


def build_menu(rows: Iterable[ItemRow]) -> Menu:
    """Every food and drink item at its lowest price, under its top-level category, both in EIOS's display order."""
    kept: list[ItemRow] = []
    left_out: list[ItemRow] = []
    for row in sorted(rows, key=lambda r: (r.category_seq, r.category_name, r.item_id)):
        (left_out if row.category_code in LEFT_OUT_CATEGORIES else kept).append(row)
    if not kept:
        raise ValueError("raw_hh_eios has no food or drink item")

    categories: dict[str, list[MenuItem]] = {}
    refs: dict[str, str] = {}
    for row in kept:
        if row.lowest_price <= 0:
            raise ValueError(f"{row.name!r} has no price above zero")
        price = to_ten_sen(row.lowest_price)
        item_slug = slug(row.name)
        if not item_slug:
            raise ValueError(f"{row.name!r} gives an empty item_ref")
        if item_slug in refs:
            raise ValueError(f"{row.name!r} and {refs[item_slug]!r} give the same item_ref itm-{item_slug}")
        refs[item_slug] = row.name
        categories.setdefault(row.category_name, []).append(
            MenuItem(row.item_id, row.name, price, None if price == row.lowest_price else row.lowest_price)
        )
    return Menu(categories, left_out)


# --- the measured fields -------------------------------------------------------


def build_outlets(rows: Iterable[StoreRow], postcodes: Mapping[str, str]) -> list[Outlet]:
    """The stores in store_code order, each with its postcode (by store name) and its volume.

    A volume is the store type's factor times a spread fixed by the store's code, divided by the mean over every store,
    so they average 1. The generator numbers outlets by their place in the list: a store added to EIOS changes the
    later stores' refs, and every volume a little.
    """
    stores = sorted(rows, key=lambda row: row.code)
    if not stores:
        raise ValueError("no active store")
    unknown = sorted({row.store_type for row in stores} - set(STORE_TYPES))
    if unknown:
        raise ValueError(f"Store types {unknown} have no volume factor: add them to eios_hh/archetype.py")
    without = [row.name for row in stores if _POSTCODE.fullmatch(postcodes.get(row.name, "")) is None]
    if without:
        raise ValueError(f"no five-digit postcode for {without}")
    weights = [STORE_TYPES[row.store_type][1] * _spread(row.code) for row in stores]
    mean = sum(weights, Decimal(0)) / len(weights)
    return [
        Outlet(
            code=row.code,
            name=row.name,
            store_type=STORE_TYPES[row.store_type][0],
            city=row.city,
            state=row.state,
            postcode=postcodes[row.name],
            volume=(weight / mean).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP),
        )
        for row, weight in zip(stores, weights, strict=True)
    ]


def _spread(code: str) -> Decimal:
    """A factor within VOLUME_SPREAD_PERCENT of 1, always the same for a code."""
    steps = 2 * VOLUME_SPREAD_PERCENT + 1
    percent = int(hashlib.sha256(code.encode()).hexdigest()[:8], 16) % steps - VOLUME_SPREAD_PERCENT
    return Decimal(100 + percent) / 100


def whole_percents(counts: Mapping[str, int], keys: Iterable[str]) -> dict[str, Decimal]:
    """Shares of counts in whole percents summing to 100 (largest remainder), in keys' order; zero shares dropped."""
    total = sum(counts.values())
    if total <= 0:
        raise ValueError("no counts to share out")
    exact = {key: Decimal(count) * 100 / total for key, count in counts.items()}
    percents = {key: int(share) for key, share in exact.items()}
    by_remainder = sorted(exact, key=lambda key: (-(exact[key] - percents[key]), key))
    for key in by_remainder[: 100 - sum(percents.values())]:
        percents[key] += 1
    unknown = set(percents) - set(keys)
    if unknown:
        raise ValueError(f"no generator value for {sorted(unknown)}")
    return {key: Decimal(percents[key]) / 100 for key in keys if percents.get(key, 0) > 0}


def mapped(counts: Mapping[str, int], mapping: Mapping[str, str], what: str) -> dict[str, int]:
    """EIOS codes' counts, summed under the generator's values; an unmapped code is an error, not dropped."""
    unmapped = sorted(code for code, count in counts.items() if count > 0 and code not in mapping)
    if unmapped:
        raise ValueError(f"{what} {unmapped} have no generator value: add them to eios_hh/archetype.py")
    result: dict[str, int] = {}
    for code, count in counts.items():
        if count > 0:
            result[mapping[code]] = result.get(mapping[code], 0) + count
    return result


def channel_mixes(measures: Measures) -> dict[str, dict[str, Decimal]]:
    """Each order type's channels, as shares of its own orders: in EIOS every delivery platform's order is a delivery."""
    by_order_type = _by_order_type(measures.channels, CHANNELS, "Channels")
    for order_type, channels in by_order_type.items():
        platforms = sorted(DELIVERY_PLATFORMS & set(channels))
        if platforms and order_type != "delivery":
            raise ValueError(f"{order_type} orders came through {platforms}: the generator's delivery platforms only deliver")
    return {order_type: whole_percents(channels, CHANNEL_KEYS) for order_type, channels in by_order_type.items()}


def payment_mixes(measures: Measures) -> dict[str, dict[str, Decimal]]:
    """Each order type's payment methods, as shares of its own payments."""
    by_order_type = _by_order_type(measures.payments, PAYMENTS, "Payment methods")
    return {order_type: whole_percents(methods, PAYMENT_KEYS) for order_type, methods in by_order_type.items()}


def _by_order_type(
    counts: Mapping[str, Mapping[str, int]], mapping: Mapping[str, str], what: str
) -> dict[str, dict[str, int]]:
    """EIOS codes' counts by service type, summed under the generator's values and order types, in ORDER_TYPE_KEYS' order."""
    by_order_type: dict[str, dict[str, int]] = {}
    for service_type, codes in counts.items():
        (order_type,) = mapped({service_type: 1}, ORDER_TYPES, "Service types")
        totals = by_order_type.setdefault(order_type, {})
        for value, count in mapped(codes, mapping, what).items():
            totals[value] = totals.get(value, 0) + count
    return {key: by_order_type[key] for key in ORDER_TYPE_KEYS if key in by_order_type}


def charges(measures: Measures) -> Charges:
    """One service charge on the order types whose every EIOS service type carries it, and one tax.

    Each must be a whole percent that an active profile holds; anything else (two rates, a charge on only some of an
    order type's EIOS service types) is an error to look at, not to average away.
    """
    by_order_type: dict[str, set[int]] = {}
    taxes: set[int] = set()
    for code, measured in measures.charges.items():
        if measured.orders == 0:
            continue
        if code not in ORDER_TYPES:
            raise ValueError(f"service type {code!r} has no generator value: add it to eios_hh/archetype.py")
        by_order_type.setdefault(ORDER_TYPES[code], set()).add(_whole_percent(measured.service_charge_percent, code))
        taxes.add(_whole_percent(measured.tax_percent, code))

    service_charge: dict[str, int] = {}
    for order_type, percents in by_order_type.items():
        if len(percents) > 1:
            raise ValueError(f"{order_type}'s EIOS service types carry different service charges: {sorted(percents)}")
        service_charge[order_type] = next(iter(percents))
    rates = set(service_charge.values()) - {0}
    if len(rates) > 1:
        raise ValueError(f"more than one service charge: {sorted(rates)}")
    if len(taxes) != 1:
        raise ValueError(f"not one tax rate: {sorted(taxes)}")
    service_charge_percent = next(iter(rates), 0)
    tax_percent = next(iter(taxes))
    _check_profile(service_charge_percent, measures.service_charge_rates, "mst_service_charge_profile")
    _check_profile(tax_percent, measures.tax_rates, "mst_tax_profile")
    order_types = [order_type for order_type in ORDER_TYPE_KEYS if service_charge.get(order_type, 0) > 0]
    return Charges(service_charge_percent, order_types, tax_percent)


def _whole_percent(percent: Decimal, where: str) -> int:
    whole = int(percent.quantize(Decimal(1), rounding=ROUND_HALF_UP))
    if abs(percent - whole) > Decimal("0.25"):
        raise ValueError(f"{where}: {percent}% is not near a whole percent")
    return whole


def _check_profile(percent: int, rates: list[Decimal], table: str) -> None:
    if percent > 0 and Decimal(percent) not in {Decimal(rate) for rate in rates}:
        raise ValueError(f"{percent}% is not a rate in {table} ({sorted(rates)})")


def void_rate(measures: Measures) -> Decimal:
    return (Decimal(measures.voided) * 100 / measures.orders).quantize(Decimal(1), rounding=ROUND_HALF_UP) / 100


def monthly_revenue_per_outlet(average_ticket: Decimal) -> int:
    """About ORDERS_A_DAY_PER_OUTLET completed orders a day at the ticket, to the nearest RM 1,000."""
    monthly = Decimal(ORDERS_A_DAY_PER_OUTLET) * average_ticket * 365 / 12
    return int((monthly / 1000).quantize(Decimal(1), rounding=ROUND_HALF_UP)) * 1000


# --- rendering -------------------------------------------------------------------


def render_catalogue(menu: Menu, measures: Measures) -> str:
    names = [f"{_scalar(item.name)}," for items in menu.categories.values() for item in items]
    prices = [f"{item.price:.2f}," for items in menu.categories.values() for item in items]
    name_width = max(len(name) for name in names) + 1
    price_width = max(len(price) for price in prices) + 1
    left_out = ", ".join(row.name for row in menu.left_out) or "nothing"
    lines = [
        f"# Hungry House's menu, from its EIOS data (raw_hh_eios as loaded on {measures.loaded_on.isoformat()}),",
        f"# written by {SCRIPT}: rerun it rather than edit this file.",
        "# Every food and drink item EIOS sells, at its lowest price in item_variant_price (price_min = price_max),",
        "# under its top-level category, in EIOS's display order; combos and add-ons are items, as EIOS sells them.",
        f"# Left out, not food or drink: {left_out}.",
        "# Prices are MYR, major units, in multiples of 10 sen.",
        f"catalogue: {NAME}",
        "currency: MYR",
        "categories:",
    ]
    for category, items in menu.categories.items():
        lines.append(f"  {_scalar(category)}:")
        for item in items:
            name = f"{_scalar(item.name)},".ljust(name_width)
            price = f"{item.price:.2f},".ljust(price_width)
            lines.append(f"    - {{ name: {name}price_min: {price}price_max: {item.price:.2f} }}")
    return "\n".join(lines) + "\n"


def render_archetype(menu: Menu, measures: Measures, outlets: Sequence[Outlet]) -> str:
    ticket = measures.average_ticket.quantize(SEN, rounding=ROUND_HALF_UP)
    revenue = monthly_revenue_per_outlet(ticket)
    order_types = whole_percents(mapped(measures.service_types, ORDER_TYPES, "Service types"), ORDER_TYPE_KEYS)
    channels = channel_mixes(measures)
    payments = payment_mixes(measures)
    charge = charges(measures)
    before = MEASURED_BEFORE.isoformat()
    lines = [
        "# Hungry House, a burger chain: the suite's demo company, from its EIOS data (raw_hh_eios as loaded on",
        f"# {measures.loaded_on.isoformat()}), written by {SCRIPT}: rerun it rather than edit this file.",
        f"# Measured over EIOS's completed orders before {before} with a food or drink line: average_ticket,",
        "# channel_mix, order_type_mix, payment_mix, void_rate (all orders), charges, and the whole menu (catalogue",
        "# hungry-house).",
        "# From EIOS's mst_store: outlets, but for postcode (data-pipeline's seed_eios_hh_outlets.csv) and volume.",
        "# By hand: brand_name, restaurant_type, timezone, each outlet's volume (from its store type),",
        "# monthly_revenue_per_outlet, customers, trading (EIOS's hours and weekdays are flat, mock: a burger chain's",
        "# day instead), popularity.",
        f"archetype: {NAME}",
        "business:",
        f"  brand_name: {BRAND_NAME}",
        "  restaurant_type: family_restaurant",
        "  currency: MYR",
        "  timezone: Asia/Kuala_Lumpur",
        _commented("  outlets:", "volume: a store's orders against the mean store's"),
        *_outlet_lines(outlets),
        _commented(
            f"  monthly_revenue_per_outlet: {revenue}",
            f"the mean store's, collected, major units: ~{ORDERS_A_DAY_PER_OUTLET} orders a day at {ticket}",
        ),
        _commented(f"  average_ticket: {ticket}", "collected, major units: food and drink lines only"),
        _commented("  channel_mix:", "by order type: a delivery platform only delivers; mini_program is EIOS's MOBILE"),
        # A mix for each order type that order_type_mix kept: a share that rounds to 0 is dropped, and its mixes with it.
        *(f"    {order_type}: {_flow(channels[order_type])}" for order_type in order_types),
        f"  order_type_mix: {_flow(order_types)}",
        _commented("  payment_mix:", "by order type"),
        *(f"    {order_type}: {_flow(payments[order_type])}" for order_type in order_types),
        f"  void_rate: {void_rate(measures)}",
        "customers:",
        _commented(f"  count: {CUSTOMERS}", "by hand: EIOS's 500 is mock"),
        _commented(f"  order_share: {CUSTOMER_ORDER_SHARE}", "by hand, of orders not on a delivery platform: EIOS's 98% is mock"),
        "charges:",
        "  service_charge: { percent: "
        f"{charge.service_charge_percent}, order_types: [{', '.join(charge.service_charge_order_types)}] }}",
        _commented(f"  tax: {{ percent: {charge.tax_percent} }}", "on net + service charge"),
        "trading:",
        _commented('  hours: { opens: "08:00", closes: "22:00" }', "EIOS trades 08–21"),
        "  peaks:",
        '    - { at: "08:45", spread_minutes: 45, weight: 0.30 }',
        '    - { at: "12:30", spread_minutes: 60, weight: 1.00 }',
        '    - { at: "19:00", spread_minutes: 75, weight: 1.20 }',
        "  base: 0.08",
        "  weekday_weights: { mon: 0.85, tue: 0.85, wed: 0.90, thu: 0.90, fri: 1.10, sat: 1.35, sun: 1.35 }",
        "menu:",
        f"  catalogue: {NAME}",
        _commented(f"  items: {menu.size}", "the whole catalogue"),
        "  categories:",
        *(f"    {_scalar(category)}: {len(items)}" for category, items in menu.categories.items()),
        "  popularity: { zipf_s: 1.0 }",
    ]
    return "\n".join(lines) + "\n"


def _outlet_lines(outlets: Sequence[Outlet]) -> list[str]:
    """One flow mapping a store, its keys aligned."""
    rows = [
        [
            f"code: {json.dumps(outlet.code)},",
            f"name: {_scalar(outlet.name)},",
            f"store_type: {_scalar(outlet.store_type)},",
            f"city: {_scalar(outlet.city)},",
            f"state: {_scalar(outlet.state)},",
            f"postcode: {json.dumps(outlet.postcode)},",
        ]
        for outlet in outlets
    ]
    widths = [max(map(len, column)) for column in zip(*rows, strict=True)]
    return [
        "    - { "
        + " ".join(cell.ljust(width) for cell, width in zip(row, widths, strict=True))
        + f" volume: {outlet.volume} }}"
        for row, outlet in zip(rows, outlets, strict=True)
    ]


def _commented(line: str, comment: str) -> str:
    return f"{line.ljust(COMMENT_COLUMN - 1)} # {comment}"


def _flow(mix: Mapping[str, Decimal]) -> str:
    return "{ " + ", ".join(f"{key}: {share:.2f}" for key, share in mix.items()) + " }"


def _scalar(text: str) -> str:
    """A YAML plain scalar when it is one, else a double-quoted string (JSON's is YAML's)."""
    looks_typed = text.lower() in _TYPED_WORDS or _NUMBER.fullmatch(text) is not None
    if _PLAIN_SCALAR.fullmatch(text) and not looks_typed:
        return text
    return json.dumps(text, ensure_ascii=False)
