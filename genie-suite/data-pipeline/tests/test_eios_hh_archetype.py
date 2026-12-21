from __future__ import annotations

from datetime import date
from decimal import Decimal

import pytest
import yaml

from eios_hh import archetype as archetype_module
from eios_hh.archetype import (
    STORE_TYPES,
    ItemRow,
    Measures,
    ServiceTypeCharges,
    StoreRow,
    build_menu,
    build_outlets,
    channel_mixes,
    charges,
    mapped,
    monthly_revenue_per_outlet,
    payment_mixes,
    render_archetype,
    render_catalogue,
    slug,
    void_rate,
    whole_percents,
)


def _row(item_id: int, name: str, category: str = "Burgers", seq: int = 1, price: str = "15.90", code: str = "") -> ItemRow:
    return ItemRow(item_id, name, code or f"CAT_{category.upper()}", category, seq, Decimal(price))


def _measures(**overrides: object) -> Measures:
    values: dict[str, object] = {
        "loaded_on": date(2026, 11, 30),
        "orders": 1000,
        "voided": 10,
        "food_orders": 900,
        "average_ticket": Decimal("82.1338"),
        "service_types": {"DINE_IN": 480, "DELIVERY": 300, "TAKEAWAY": 120},
        "channels": {
            "DINE_IN": {"POS": 310, "QR": 80, "MOBILE": 50, "KIOSK": 40},
            "TAKEAWAY": {"POS": 84, "QR": 12, "MOBILE": 12, "KIOSK": 12},
            "DELIVERY": {"GRABFOOD": 120, "SHOPEEFOOD": 120, "FOODPANDA": 60},
        },
        "payments": {
            "DINE_IN": {"CARD": 192, "EWALLET": 192, "CASH": 96},
            "TAKEAWAY": {"CARD": 48, "EWALLET": 48, "CASH": 24},
            "DELIVERY": {"EWALLET": 300},
        },
        "charges": {
            "DINE_IN": ServiceTypeCharges(480, Decimal("10.002"), Decimal("7.998")),
            "DELIVERY": ServiceTypeCharges(300, Decimal("0"), Decimal("8.001")),
            "TAKEAWAY": ServiceTypeCharges(120, Decimal("0"), Decimal("8.000")),
        },
        "service_charge_rates": [Decimal("10.00"), Decimal("0.00")],
        "tax_rates": [Decimal("8.00"), Decimal("0.00")],
        "customers": 500,
    }
    values.update(overrides)
    return Measures(**values)  # type: ignore[arg-type]


STORE_ROWS = [
    StoreRow("140001", "Suria KLCC", "Premium Flagship", "Kuala Lumpur", "Kuala Lumpur"),
    StoreRow("140002", "Gurney Plaza", "Mall Inline", "George Town", "Penang"),
    StoreRow("140003", "Nasi: Corner", "Standalone Restauran", "Ipoh", "Perak"),
    StoreRow("140004", "Cloud One", "Cloud Kitchen", "Shah Alam", "Selangor"),
]
POSTCODES = {"Suria KLCC": "50088", "Gurney Plaza": "10250", "Nasi: Corner": "01000", "Cloud One": "40000"}

MENU_ROWS = [
    _row(2, "Smoky BBQ Beef Burger", price="18.90"),
    _row(1, "Classic Beef Burger"),
    _row(47, "Family Feast", "Combo Meals", 9, "89.90", "CAT_COMBO_MEALS"),
    _row(55, "Add Cheese Slice", "Add-ons", 10, "2.50", "CAT_ADD_ONS"),
    _row(32, "Café Latte", "Coffee", 11, "11.90"),
    _row(26, "Egg & Cheese Muffin", "Breakfast", 8, "8.90"),
    _row(65, "Gift Card RM50", "Merchandise", 19, "50.00", "CAT_MERCHANDISE"),
    _row(62, "Reusable Tumbler", "Merchandise", 19, "29.90", "CAT_MERCHANDISE"),
]


def test_build_menu_orders_top_level_categories_and_items_by_eios_display_order() -> None:
    menu = build_menu(MENU_ROWS)

    assert list(menu.categories) == ["Burgers", "Breakfast", "Combo Meals", "Add-ons", "Coffee"]
    assert [item.name for item in menu.categories["Burgers"]] == ["Classic Beef Burger", "Smoky BBQ Beef Burger"]
    assert menu.size == 6
    assert menu.item_ids == [1, 2, 26, 47, 55, 32]


def test_build_menu_leaves_out_merchandise_and_the_gift_card() -> None:
    menu = build_menu(MENU_ROWS)

    assert [row.name for row in menu.left_out] == ["Reusable Tumbler", "Gift Card RM50"]
    assert 65 not in menu.item_ids


def test_build_menu_rounds_a_price_to_10_sen_and_says_so() -> None:
    menu = build_menu([_row(1, "Odd Burger", price="15.95"), _row(2, "Even Burger", price="15.90")])

    odd, even = menu.categories["Burgers"]
    assert (odd.price, odd.rounded_from) == (Decimal("16.00"), Decimal("15.95"))
    assert (even.price, even.rounded_from) == (Decimal("15.90"), None)


def test_build_menu_refuses_two_items_with_one_item_ref() -> None:
    with pytest.raises(ValueError, match="itm-iced-tea"):
        build_menu([_row(1, "Iced Tea"), _row(2, "Iced-Tea")])


def test_slug_matches_the_generators() -> None:
    assert slug("Café Latte") == "caf-latte"
    assert slug("Egg & Cheese Muffin") == "egg-cheese-muffin"


def test_whole_percents_sum_to_100_by_largest_remainder_in_the_keys_order() -> None:
    shares = whole_percents({"ewallet": 54545, "card": 24557, "cash": 12288}, ("card", "ewallet", "cash"))

    assert shares == {"card": Decimal("0.27"), "ewallet": Decimal("0.6"), "cash": Decimal("0.13")}
    assert list(shares) == ["card", "ewallet", "cash"]
    assert sum(shares.values()) == 1


def test_whole_percents_drops_a_share_that_rounds_to_zero() -> None:
    assert whole_percents({"pos": 999, "app": 1}, ("pos", "mini_program", "app")) == {"pos": Decimal(1)}


def test_mapped_sums_eios_codes_under_the_generators_values() -> None:
    counts = mapped({"DINE_IN": 54, "TAKEAWAY": 14, "DELIVERY": 32}, {"DINE_IN": "dine_in", "TAKEAWAY": "takeaway", "DELIVERY": "takeaway"}, "x")

    assert counts == {"dine_in": 54, "takeaway": 46}


def test_mapped_refuses_an_eios_code_it_has_no_value_for() -> None:
    with pytest.raises(ValueError, match="WEB"):
        mapped({"POS": 10, "WEB": 1}, {"POS": "pos"}, "Channels")


def test_charges_finds_the_service_charge_on_dine_in_and_one_tax() -> None:
    found = charges(_measures())

    assert (found.service_charge_percent, found.service_charge_order_types, found.tax_percent) == (10, ["dine_in"], 8)


def test_channel_mixes_share_out_each_order_types_own_orders() -> None:
    # raw_hh_eios's food orders, as loaded on 2026-11-30
    mixes = channel_mixes(
        _measures(
            channels={
                "DELIVERY": {"SHOPEEFOOD": 11512, "GRABFOOD": 10873, "FOODPANDA": 5931},
                "DINE_IN": {"POS": 28694, "QR": 7449, "MOBILE": 4764, "KIOSK": 3533},
                "TAKEAWAY": {"POS": 7278, "QR": 1933, "MOBILE": 1233, "KIOSK": 893},
            }
        )
    )

    in_store = {"pos": Decimal("0.64"), "mini_program": Decimal("0.11"), "qr": Decimal("0.17"), "kiosk": Decimal("0.08")}
    assert mixes == {
        "dine_in": in_store,
        "takeaway": in_store,
        "delivery": {"grabfood": Decimal("0.38"), "shopeefood": Decimal("0.41"), "foodpanda": Decimal("0.21")},
    }
    assert list(mixes) == ["dine_in", "takeaway", "delivery"]
    assert list(mixes["dine_in"]) == ["pos", "mini_program", "qr", "kiosk"]


def test_channel_mixes_refuses_a_delivery_platform_on_an_order_that_is_not_a_delivery() -> None:
    channels = _measures().channels | {"TAKEAWAY": {"POS": 119, "GRABFOOD": 1}}

    with pytest.raises(ValueError, match=r"takeaway.*grabfood"):
        channel_mixes(_measures(channels=channels))


@pytest.mark.parametrize("channels", [{"DINE_IN": {"BEEP": 3}}, {"DRIVE_THRU": {"POS": 3}}])
def test_channel_mixes_refuses_an_eios_code_it_has_no_value_for(channels: dict[str, dict[str, int]]) -> None:
    with pytest.raises(ValueError, match="BEEP|DRIVE_THRU"):
        channel_mixes(_measures(channels=channels))


def test_payment_mixes_share_out_each_order_types_own_payments() -> None:
    # raw_hh_eios's food orders, as loaded on 2026-11-30
    mixes = payment_mixes(
        _measures(
            payments={
                "DELIVERY": {"EWALLET": 28316},
                "DINE_IN": {"CARD": 17925, "EWALLET": 17493, "CASH": 9022},
                "TAKEAWAY": {"EWALLET": 4744, "CARD": 4419, "CASH": 2174},
            }
        )
    )

    assert mixes == {
        "dine_in": {"card": Decimal("0.40"), "ewallet": Decimal("0.40"), "cash": Decimal("0.20")},
        "takeaway": {"card": Decimal("0.39"), "ewallet": Decimal("0.42"), "cash": Decimal("0.19")},
        "delivery": {"ewallet": Decimal("1")},
    }
    assert list(mixes) == ["dine_in", "takeaway", "delivery"]
    assert list(mixes["takeaway"]) == ["card", "ewallet", "cash"]


@pytest.mark.parametrize("payments", [{"DINE_IN": {"VOUCHER": 3}}, {"DRIVE_THRU": {"CASH": 3}}])
def test_payment_mixes_refuses_an_eios_code_it_has_no_value_for(payments: dict[str, dict[str, int]]) -> None:
    with pytest.raises(ValueError, match="VOUCHER|DRIVE_THRU"):
        payment_mixes(_measures(payments=payments))


def test_an_order_type_too_small_for_a_share_gets_no_mix() -> None:
    measures = _measures(
        service_types={"DINE_IN": 700, "DELIVERY": 300, "TAKEAWAY": 1},
        channels=_measures().channels | {"TAKEAWAY": {"POS": 1}},
    )
    business = yaml.safe_load(render_archetype(build_menu(MENU_ROWS), measures, build_outlets(STORE_ROWS, POSTCODES)))["business"]

    assert list(business["order_type_mix"]) == ["dine_in", "delivery"]
    assert list(business["channel_mix"]) == list(business["payment_mix"]) == ["dine_in", "delivery"]


def test_charges_names_every_order_type_with_the_service_charge() -> None:
    measured = _measures().charges | {"DELIVERY": ServiceTypeCharges(300, Decimal("10"), Decimal("8"))}

    assert charges(_measures(charges=measured)).service_charge_order_types == ["dine_in", "delivery"]


def test_charges_refuses_a_service_charge_on_only_some_of_an_order_types_service_types(monkeypatch: pytest.MonkeyPatch) -> None:
    # No two EIOS service types are one order type today; the rule is for the next one added.
    monkeypatch.setitem(archetype_module.ORDER_TYPES, "DELIVERY", "takeaway")
    measured = _measures().charges | {"DELIVERY": ServiceTypeCharges(300, Decimal("10"), Decimal("8"))}

    with pytest.raises(ValueError, match="takeaway"):
        charges(_measures(charges=measured))


def test_charges_refuses_a_rate_no_profile_holds() -> None:
    with pytest.raises(ValueError, match="mst_tax_profile"):
        charges(_measures(tax_rates=[Decimal("6.00")]))


def test_charges_refuses_a_rate_far_from_a_whole_percent() -> None:
    measured = _measures().charges | {"DINE_IN": ServiceTypeCharges(480, Decimal("5.4"), Decimal("8"))}

    with pytest.raises(ValueError, match="whole percent"):
        charges(_measures(charges=measured))


def test_void_rate_is_a_whole_percent() -> None:
    assert void_rate(_measures(orders=92352, voided=962)) == Decimal("0.01")


def test_monthly_revenue_gives_about_10000_orders_a_day_over_78_stores_at_the_ticket() -> None:
    revenue = monthly_revenue_per_outlet(Decimal("82.13"))

    assert revenue == 320000
    assert revenue * 12 / 365 / 82.13 * 78 == pytest.approx(10_000, abs=50)


def test_outlets_are_the_stores_in_code_order_with_their_postcodes() -> None:
    outlets = build_outlets(reversed(STORE_ROWS), POSTCODES)

    assert [outlet.code for outlet in outlets] == ["140001", "140002", "140003", "140004"]
    assert [outlet.postcode for outlet in outlets] == ["50088", "10250", "01000", "40000"]
    assert outlets == build_outlets(STORE_ROWS, POSTCODES)


def test_outlets_complete_the_store_type_eios_cuts_short() -> None:
    assert build_outlets(STORE_ROWS, POSTCODES)[2].store_type == "Standalone Restaurant"


def test_outlet_volumes_average_1_and_follow_the_store_type() -> None:
    volumes = [outlet.volume for outlet in build_outlets(STORE_ROWS, POSTCODES)]

    assert sum(volumes) / len(volumes) == pytest.approx(Decimal(1), abs=Decimal("0.01"))
    assert all(volume == volume.quantize(Decimal("0.01")) for volume in volumes)
    assert volumes[0] > volumes[1] > volumes[3]


def test_outlet_volumes_differ_within_a_type_by_at_most_15_percent_either_way() -> None:
    rows = [StoreRow(f"14{n:04}", f"Store {n}", "Mall Inline", "Ipoh", "Perak") for n in range(1, 61)]
    volumes = [outlet.volume for outlet in build_outlets(rows, {row.name: "30000" for row in rows})]

    assert len(set(volumes)) > 10
    assert max(volumes) / min(volumes) <= Decimal("1.15") / Decimal("0.85") + Decimal("0.02")


def test_an_unknown_store_type_is_refused() -> None:
    row = StoreRow("140005", "Pop Up", "Pop-up", "Ipoh", "Perak")

    with pytest.raises(ValueError, match=r"Store types \['Pop-up'\]"):
        build_outlets([*STORE_ROWS, row], POSTCODES | {"Pop Up": "30000"})


@pytest.mark.parametrize("postcode", [None, "", "1025"])
def test_a_store_without_a_five_digit_postcode_is_refused(postcode: str | None) -> None:
    postcodes = {name: code for name, code in POSTCODES.items() if name != "Gurney Plaza"}
    if postcode is not None:
        postcodes["Gurney Plaza"] = postcode

    with pytest.raises(ValueError, match="Gurney Plaza"):
        build_outlets(STORE_ROWS, postcodes)


def test_no_stores_is_refused() -> None:
    with pytest.raises(ValueError, match="no active store"):
        build_outlets([], POSTCODES)


def test_every_store_type_has_a_volume_factor_above_0() -> None:
    assert len(STORE_TYPES) == 12
    assert all(factor > 0 for _, factor in STORE_TYPES.values())


def test_render_catalogue_is_the_generators_shape() -> None:
    text = render_catalogue(build_menu(MENU_ROWS), _measures())
    data = yaml.safe_load(text)

    assert set(data) == {"catalogue", "currency", "categories"}
    assert data["catalogue"] == "hungry-house"
    assert data["categories"]["Breakfast"] == [{"name": "Egg & Cheese Muffin", "price_min": 8.9, "price_max": 8.9}]
    assert data["categories"]["Coffee"][0]["name"] == "Café Latte"
    assert "Gift Card RM50" not in [item["name"] for items in data["categories"].values() for item in items]
    assert "raw_hh_eios as loaded on 2026-11-30" in text


def test_render_catalogue_quotes_a_name_yaml_would_misread() -> None:
    menu = build_menu([_row(1, "Burger: Double, Cheese"), _row(2, "True"), _row(3, "1990")])
    items = yaml.safe_load(render_catalogue(menu, _measures()))["categories"]["Burgers"]

    assert [item["name"] for item in items] == ["Burger: Double, Cheese", "True", "1990"]


def test_render_archetype_writes_the_measured_fields_and_says_which_are_by_hand() -> None:
    menu = build_menu(MENU_ROWS)
    text = render_archetype(menu, _measures(), build_outlets(STORE_ROWS, POSTCODES))
    data = yaml.safe_load(text)
    business = data["business"]

    assert business["average_ticket"] == 82.13
    assert business["monthly_revenue_per_outlet"] == 320000
    assert [outlet["name"] for outlet in business["outlets"]] == ["Suria KLCC", "Gurney Plaza", "Nasi: Corner", "Cloud One"]
    assert business["outlets"][2] == {
        "code": "140003",
        "name": "Nasi: Corner",
        "store_type": "Standalone Restaurant",
        "city": "Ipoh",
        "state": "Perak",
        "postcode": "01000",
        "volume": float(build_outlets(STORE_ROWS, POSTCODES)[2].volume),
    }
    assert business["restaurant_type"] == "family_restaurant"
    assert business["order_type_mix"] == {"dine_in": 0.53, "takeaway": 0.13, "delivery": 0.34}
    assert business["channel_mix"] == {
        "dine_in": {"pos": 0.65, "mini_program": 0.10, "qr": 0.17, "kiosk": 0.08},
        "takeaway": {"pos": 0.70, "mini_program": 0.10, "qr": 0.10, "kiosk": 0.10},
        "delivery": {"grabfood": 0.40, "shopeefood": 0.40, "foodpanda": 0.20},
    }
    assert business["payment_mix"] == {
        "dine_in": {"card": 0.4, "ewallet": 0.4, "cash": 0.2},
        "takeaway": {"card": 0.4, "ewallet": 0.4, "cash": 0.2},
        "delivery": {"ewallet": 1.0},
    }
    assert business["void_rate"] == 0.01
    assert data["customers"] == {"count": 40000, "order_share": 0.3}
    assert data["charges"] == {"service_charge": {"percent": 10, "order_types": ["dine_in"]}, "tax": {"percent": 8}}
    assert data["menu"]["items"] == 6
    assert data["menu"]["categories"] == {"Burgers": 2, "Breakfast": 1, "Combo Meals": 1, "Add-ons": 1, "Coffee": 1}
    assert "provisional" not in text.lower()
    assert "# By hand: brand_name, restaurant_type," in text


def test_rendering_is_deterministic() -> None:
    menu = build_menu(MENU_ROWS)
    archetype = render_archetype(menu, _measures(), build_outlets(STORE_ROWS, POSTCODES))

    assert archetype == render_archetype(
        build_menu(reversed(MENU_ROWS)), _measures(), build_outlets(reversed(STORE_ROWS), POSTCODES)
    )
    assert render_catalogue(menu, _measures()) == render_catalogue(build_menu(reversed(MENU_ROWS)), _measures())
