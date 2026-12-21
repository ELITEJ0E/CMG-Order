"""A fake Mobile App Backend, run against the CDP's consumer API (contract: docs/plans/customer-data-platform/
contracts/genie-mini-program-cdp.md, v0.17, §3.5 to §3.9) to check the Member's own account (CDP slice 13c),
points offers (slice 13g), Vouchers (slices 7 and 13f), the reward shop (slices 13d and 13e) and push (slice 9c) end
to end.

Needs running: Keycloak (docker compose -f infra/docker/docker-compose.dev.yml up keycloak), with the `genie-mobile-app` client (bin/setup adds it to a realm
imported before it existed), and the CDP on :8002, migrated, with its queue workers (`composer run dev` in apps/cdp).
Uses only the standard library, and `php` for the CDP's VoucherSeeder, RewardSeeder and PointsOfferSeeder.

    python3 infra/fake-pos/fake_mobile_app.py

It acts as Tenant 3, Hungry House, at outlet OUT-12. Each run signs a new phone in, which signs it up, with the code
from the CDP's otp log. With loyalty on, the CDP's PointsOfferSeeder offers the new Member 100 points for completing
their profile: the app lists it, and completing the profile earns the points once. Then it runs the CDP's
VoucherSeeder, which puts an RM5-off Voucher (RM20 minimum spend) in every Member's Wallet: Campaigns issue Vouchers to Segments, which a new Member is in only after the night's build. The app
holds the Voucher on an order, and the CDP picks the copy, and Genie POS reports the order completed with the channel `app`, which uses it (slice 7, D10's
assumption: the app's orders reach Genie POS through the Mini Program Backend). Then the RewardSeeder offers an RM3-off
Voucher for 20 points to every Member, and the same Voucher for 10 points to the top Tier only. The Member, who earned
points on an RM100 app order, exchanges points for the first twice, holding two unused copies, and is refused the
second, as a new Member is on the first Tier. The Wallet lists the Reward's Voucher once, with its two copies.
Before the reward shop, the till voids the order that used the RM5-off Voucher, which gives the copy back to the
Wallet (slice 06b).

Last, push (slice 9c): the app registers an Android phone (FCM) and an iPhone (APNs, sandbox), the Member allows push,
and a test push, sent as staff's test send is to a test account, reaches both phones on the CDP's fake push gateway,
with the data the app reads when it is tapped. After the Member signs out on the Android phone, the next reaches the
iPhone only. Needs the CDP's PUSH_GATEWAYS to be `fake`, as in development.
"""

from __future__ import annotations

import os
import pathlib
import re
import json
import subprocess
import sys
import time
import uuid

from fake_mini_program import CLIENT_SECRET as MINI_PROGRAM_CLIENT_SECRET, POS_CLIENT_SECRET, TENANT_ID, ServiceClient, sign_in
from fake_pos import OUTLET, PROCESSING_TIMEOUT_SECONDS, Response, event, expect, mobile, step

CLIENT_SECRET = os.environ.get("FAKE_MOBILE_APP_CLIENT_SECRET", "dev-genie-mobile-app-secret")
CDP_APP = pathlib.Path(__file__).resolve().parents[2] / "apps/cdp"
SEEDED = "RM5 off (seeded)"
SEEDED_REWARD = "RM3 off (seeded reward)"
SEEDED_PROFILE_OFFER = "Complete your profile (seeded)"
TOP_TIER_REWARD = "RM3 off (seeded reward, top Tier)"


def seed(seeder: str) -> str:
    seeded = subprocess.run(["php", "artisan", "db:seed", f"--class={seeder}", "--no-interaction"], cwd=CDP_APP, capture_output=True, text=True)
    expect(seeded.returncode == 0, f"{seeder}: {seeded.stdout}{seeded.stderr}")
    return seeded.stdout


def seed_voucher() -> None:
    """Puts the seeded Voucher in every Member's Wallet who has no copy of it, the new Member's among them."""
    seed("VoucherSeeder")


def wallet(app: ServiceClient, member_id: str, **order: str | int) -> list[dict]:
    listed = app.get(f"members/{member_id}/vouchers", {key: str(value) for key, value in order.items()})
    expect(listed.status == 200, f"The Wallet: {listed}")
    return listed.json()["data"]


def seeded_copy(app: ServiceClient, member_id: str, **order: str | int) -> dict | None:
    return next((entry for entry in wallet(app, member_id, **order) if entry["name"] == SEEDED), None)


def hold(app: ServiceClient, member_id: str, voucher_id: int, order_id: str, amount_due: int = 2190) -> Response:
    return app.post("vouchers/reservations", {
        "member_id": member_id,
        "voucher_id": voucher_id,
        "order_id": order_id,
        "outlet_id": OUTLET,
        "order_type": "pickup",
        "amount_due": amount_due,
    })


def app_order_completed(order_id: str, member_id: str, collected: int, held: Response | None = None) -> dict:
    """Genie POS's OrderCompleted for an app order: the app's order ID, the channel `app`, and the Voucher's
    reservation with the discount it gave, when one was held."""
    reservations = [held.json()["reservation_id"]] if held else []
    voucher_discount = held.json()["discount"] if held else 0
    return event("OrderCompleted", {
        "pos_order_id": order_id,
        "order_version": 1,
        "outlet_id": OUTLET,
        "business_date": time.strftime("%Y-%m-%d"),
        "completed_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "captured_offline": False,
        "channel": "app",
        "order_type": "pickup",
        "member": {"member_id": member_id},
        "lines": [{"line_id": "1", "item_id": "BUR-001", "qty": 1, "unit_price": collected + voucher_discount, "voucher_discount": voucher_discount, "net": collected}],
        "totals": {"gross": collected + voucher_discount, "voucher_discount": voucher_discount, "collected": collected, "currency": "MYR"},
        "reservations": reservations,
    })


def the_wallet(app: ServiceClient, member_id: str) -> int:
    copy = seeded_copy(app, member_id, outlet_id=OUTLET, order_type="pickup", amount_due=2190)
    expect(copy is not None, f"The seeded Voucher is not in the Wallet: {wallet(app, member_id)}")
    expect((copy["copies"], copy["applicable"], copy["discount"], copy["holds"]) == (1, True, 500, []), f"The Voucher on a RM21.90 order: {copy}")
    step("the Wallet lists the seeded Voucher: it applies to a RM21.90 Pickup, for RM5.00 off")

    small = seeded_copy(app, member_id, amount_due=1500)
    expect((small["applicable"], small["not_applicable_reason"]) == (False, "min_spend_not_met"), f"The Voucher on a RM15.00 order: {small}")
    step("on a RM15.00 order it does not apply, and says why (min_spend_not_met)")
    return copy["voucher_id"]


def hold_and_release(app: ServiceClient, member_id: str, voucher_id: int) -> None:
    held = hold(app, member_id, voucher_id, str(uuid.uuid4()))
    expect(held.status == 201 and (held.json()["status"], held.json()["discount"], held.json()["voucher_id"]) == ("held", 500, voucher_id), f"Hold the Voucher: {held}")
    expect([hold["reservation_id"] for hold in seeded_copy(app, member_id)["holds"]] == [held.json()["reservation_id"]], "The Wallet must show the hold")
    reservation = held.json()["reservation_id"]

    released = app.delete(f"vouchers/reservations/{reservation}")
    again = app.delete(f"vouchers/reservations/{reservation}")
    expect(released.status == 200 and released.json()["status"] == "released" and again.status == 200, f"Release: {released}, then {again}")
    expect(seeded_copy(app, member_id)["holds"] == [], "The released Voucher must be free again")
    step("held on an abandoned order (201), then released (200), safely again, and free again")


def use(app: ServiceClient, till: ServiceClient, member_id: str, voucher_id: int) -> str:
    order = str(uuid.uuid4())
    held = hold(app, member_id, voucher_id, order)
    expect(held.status == 201, f"Hold the Voucher: {held}")
    expect(held.json()["discount"] == 500, f"RM5 off: {held.json()}")
    step("held on the order the customer pays: RM5.00 off")

    # RM21.90 less RM5, and 6% SST, come to RM17.91: the app's bill, not the CDP's.
    reported = till.post("events", {"events": [app_order_completed(order, member_id, 1791, held)]})
    expect(reported.status == 202 and reported.json()["results"][0]["status"] == "accepted", f"Genie POS reports the order: {reported}")
    deadline = time.monotonic() + PROCESSING_TIMEOUT_SECONDS
    while seeded_copy(app, member_id) is not None:
        expect(time.monotonic() < deadline, f"The order was not processed in {PROCESSING_TIMEOUT_SECONDS}s (is a queue worker running?)")
        time.sleep(1)
    step("Genie POS reports the app order completed (channel app), which uses the Voucher: it leaves the Wallet")

    spent = app.delete(f"vouchers/reservations/{held.json()['reservation_id']}")
    late = hold(app, member_id, voucher_id, str(uuid.uuid4()))
    expect(spent.status == 409 and spent.json()["code"] == "reservation_spent", f"Release a used Voucher: {spent}")
    expect(late.status == 404 and late.json()["code"] == "voucher_not_found", f"Hold a used Voucher: {late}")
    step("a used Voucher cannot be released (409 reservation_spent), or held again with no copy left (404 voucher_not_found)")
    return order


def give_back(app: ServiceClient, till: ServiceClient, member_id: str, order: str) -> None:
    """The till voids the order that used the Voucher: its copy is back in the Wallet, unused (slice 06b, D10)."""
    void = event("OrderVoided", {"pos_order_id": order, "order_version": 2})
    reported = till.post("events", {"events": [void]})
    expect(reported.status == 202 and reported.json()["results"][0]["status"] == "accepted", f"The void: {reported}")
    deadline = time.monotonic() + PROCESSING_TIMEOUT_SECONDS
    while (copy := seeded_copy(app, member_id)) is None:
        expect(time.monotonic() < deadline, f"The void was not processed in {PROCESSING_TIMEOUT_SECONDS}s")
        time.sleep(1)
    expect((copy["copies"], copy["holds"]) == (1, []), f"The copy given back: {copy}")
    step("the till voids the order, which gives the Voucher back: it is in the Wallet again, unused")


def available(app: ServiceClient, member_id: str) -> int:
    account = app.get(f"members/{member_id}")
    expect(account.status == 200, f"The account: {account}")
    return account.json()["standing"]["points_available"]


def shop_reward(app: ServiceClient, member_id: str, name: str = SEEDED_REWARD) -> dict | None:
    listed = app.get("rewards", {"member_id": member_id})
    expect(listed.status == 200, f"The reward shop: {listed}")
    return next((reward for reward in listed.json()["data"] if reward["name"] == name), None)


def reward_shop(app: ServiceClient, till: ServiceClient, member_id: str) -> None:
    seeded = seed("RewardSeeder")
    top_tier = re.search(r"Reward (\d+) is on sale for \d+ points to Tier ", seeded)
    expect(top_tier is not None, f"RewardSeeder named no top-Tier Reward: {seeded}")
    before = available(app, member_id)
    reward = shop_reward(app, member_id)
    expect(reward is not None and reward["unused_copies"] == 0, f"The seeded Reward is not in the shop: {reward}")
    expect(shop_reward(app, member_id, TOP_TIER_REWARD) is None, "A new Member must not see the top Tier's Reward")
    step(f"the reward shop offers the seeded Reward for {reward['points']} points (the Member can spend {before}), and not the top Tier's")

    reported = till.post("events", {"events": [app_order_completed(str(uuid.uuid4()), member_id, 10000)]})
    expect(reported.status == 202 and reported.json()["results"][0]["status"] == "accepted", f"Genie POS reports the order: {reported}")
    deadline = time.monotonic() + PROCESSING_TIMEOUT_SECONDS
    while available(app, member_id) <= before:
        expect(time.monotonic() < deadline, f"The order was not processed in {PROCESSING_TIMEOUT_SECONDS}s (is a queue worker running?)")
        time.sleep(1)
    points = available(app, member_id)
    reward = shop_reward(app, member_id)
    expect(reward["affordable"] is True, f"After an RM100 order the Reward must be affordable: {reward}")
    step(f"an RM100.00 app order earns points: {points} to spend, and the Reward is affordable")

    exchanged = app.post(f"rewards/{reward['reward_id']}/exchanges", {"member_id": member_id})
    expect(exchanged.status == 201, f"Exchange: {exchanged}")
    body = exchanged.json()
    expect((body["points"], body["member"]["points_available"]) == (reward["points"], points - reward["points"]), f"The exchange: {body}")
    entry = next((entry for entry in wallet(app, member_id) if entry["voucher_id"] == reward["voucher_id"]), None)
    expect(entry is not None and entry["copies"] == 1, f"The Reward's copy is not in the Wallet: {wallet(app, member_id)}")
    history = app.get(f"members/{member_id}/points").json()["data"][0]
    expect((history["kind"], history["points"], history["member_voucher_id"]) == ("redeem", -reward["points"], body["member_voucher_id"]), f"The points history: {history}")
    step(f"exchanged (201): {reward['points']} points spent as a redeem entry, and the RM3-off copy is in the Wallet")

    again = app.post(f"rewards/{reward['reward_id']}/exchanges", {"member_id": member_id})
    expect(again.status == 201 and again.json()["member_voucher_id"] != body["member_voucher_id"], f"Exchange again: {again}")
    expect(shop_reward(app, member_id)["unused_copies"] == 2, f"The shop must count two unused copies: {shop_reward(app, member_id)}")
    entry = next(entry for entry in wallet(app, member_id) if entry["voucher_id"] == reward["voucher_id"])
    expect(entry["copies"] == 2, f"The Wallet must list the Voucher once with two copies: {entry}")
    step("exchanging again while the first copy is unused adds a second copy (201; unused_copies 2; one Wallet entry, copies 2)")

    refused = app.post(f"rewards/{top_tier.group(1)}/exchanges", {"member_id": member_id})
    expect(refused.status == 409 and refused.json()["code"] == "reward_not_for_tier", f"Exchange the top Tier's Reward: {refused}")
    step("the top Tier's Reward is refused to the new Member (409 reward_not_for_tier)")


def account(app: ServiceClient, phone: str, member_id: str) -> None:
    """The Member's own account (slice 13c), the app's only: what they see, and what they change, recorded as the app's."""
    shown = app.get(f"members/{member_id}")
    expect(shown.status == 200, f"The account: {shown}")
    mine = shown.json()
    expect((mine["phone"], mine["first_name"], mine["consent"]) == (phone, "Mei", {"sms": True, "email": False, "whatsapp": True, "push": False}) and "notes" not in mine, f"The account: {mine}")
    step("the Member's account shows their phone, name and the consent they left ticked, and no staff notes")

    emailed = app.put(f"members/{member_id}/consent", {"email": True})
    expect(emailed.status == 200 and emailed.json()["consent"]["email"] is True and emailed.json()["email"] is None, f"Email consent: {emailed}")
    step("they consent to email before giving an address (200, R4)")

    edited = app.patch(f"members/{member_id}", {"last_name": "Tan", "email": f"mei.{phone[-4:]}@example.my", "phone": "0100000000"})
    expect(edited.status == 200 and (edited.json()["last_name"], edited.json()["phone"]) == ("Tan", phone), f"Edit the profile: {edited}")
    step("they add a last name and an email (200); the phone is not theirs to change")

    withdrawn = app.put(f"members/{member_id}/consent", {"sms": False})
    regranted = app.put(f"members/{member_id}/consent", {"sms": True})
    expect(withdrawn.status == 200 and withdrawn.json()["consent"]["sms"] is False and regranted.json()["consent"]["sms"] is True, f"Change consent: {withdrawn}, then {regranted}")
    step("they opt out of SMS, then back in (200 each)")

    visits = app.get(f"members/{member_id}/visits")
    expect(visits.status in (403, 404, 405), f"Visits: {visits}")
    step(f"there are no Visits in the consumer API ({visits.status}, R7)")


def points_history(app: ServiceClient, member_id: str) -> list[dict]:
    listed = app.get(f"members/{member_id}/points")
    expect(listed.status == 200, f"The points history: {listed}")
    return listed.json()["data"]


def points_offers(app: ServiceClient, member_id: str) -> None:
    """Points offers (slice 13g): those that reached the Member, and the profile points earned once, by their own edit."""
    seeded = seed("PointsOfferSeeder")
    if "Loyalty is off" in seeded:
        step("points offers skipped: loyalty is off for Hungry House")
        return

    offers = {offer["name"]: offer for offer in app.get(f"members/{member_id}/offers").json()["data"]}
    profile = offers.get(SEEDED_PROFILE_OFFER)
    expect(profile is not None and (profile["kind"], profile["points"], profile["used"]) == ("profile", 100, False), f"The profile offer: {offers}")
    step("the app lists the Member's open offer: 100 points for a complete profile")

    completed = app.patch(f"members/{member_id}", {"birthday": "1994-03-08", "gender": "female"})
    expect(completed.status == 200, f"Complete the profile: {completed}")
    latest = points_history(app, member_id)[0]
    expect((latest["kind"], latest["points"], latest["offer_name"]) == ("profile", 100, SEEDED_PROFILE_OFFER), f"The profile points: {latest}")
    step("completing the profile in the app earns its 100 points, named after the offer")

    app.patch(f"members/{member_id}", {"birthday": None})
    app.patch(f"members/{member_id}", {"birthday": "1994-03-08"})
    earned = [entry for entry in points_history(app, member_id) if entry["kind"] == "profile"]
    used = {offer["name"]: offer["used"] for offer in app.get(f"members/{member_id}/offers").json()["data"]}
    expect(len(earned) == 1 and used.get(SEEDED_PROFILE_OFFER) is True, f"Profile points again: {earned}, {used}")
    step("clearing the birthday and filling it in again earns nothing more; the offer shows as used")


def test_push(member_id: str) -> list[dict]:
    """Sends a test push to the Member's active phones as a staff test send does (slice 9c, D16), and returns what the
    fake push gateway took for them, newest first."""
    code = (
        "\\App\\Tenancy\\CurrentTenant::run(%d, function () { "
        "$member = \\App\\Customer\\Members\\Member::query()->findOrFail('%s'); "
        "app(\\App\\Customer\\Push\\PushDeliveries::class)->test($member, new \\App\\Messaging\\PushText('Hungry House', 'A test push.'), "
        "\\App\\Customer\\Push\\PushLink::of(\\App\\Customer\\Offers\\OfferKind::Profile, null), 0); }); "
        "echo json_encode(app(\\App\\Customer\\Push\\FakePushGateway::class)->all());"
    ) % (TENANT_ID, member_id)
    sent = subprocess.run(["php", "artisan", "tinker", "--execute", code], cwd=CDP_APP, capture_output=True, text=True)
    expect(sent.returncode == 0, f"The test push: {sent.stdout}{sent.stderr}")
    return json.loads(sent.stdout.strip().splitlines()[-1])


def push(app: ServiceClient, member_id: str) -> None:
    """The phones the Member uses the app on (slice 9c, §3.9), push consent, and a push to each phone."""
    android, iphone = f"fake-android-{uuid.uuid4()}", f"fake-iphone-{uuid.uuid4()}"
    tokens = {android: f"fcm-{uuid.uuid4()}", iphone: f"apns-{uuid.uuid4().hex}"}

    registered = app.put(f"members/{member_id}/devices/{android}", {"platform": "android", "provider": "fcm", "token": tokens[android]})
    expect(registered.status == 204, f"Register the Android phone: {registered}")
    registered = app.put(f"members/{member_id}/devices/{iphone}", {"platform": "ios", "provider": "apns", "token": tokens[iphone], "environment": "sandbox"})
    expect(registered.status == 204, f"Register the iPhone: {registered}")
    step("the app registers an Android phone's FCM token and an iPhone's APNs token at sign-in (204 each)")

    mismatched = app.put(f"members/{member_id}/devices/{android}", {"platform": "android", "provider": "apns", "token": tokens[android], "environment": "production"})
    expect(mismatched.status == 400 and mismatched.json()["code"] == "invalid_request", f"An Android APNs token: {mismatched}")
    step("an Android phone's token is FCM's only (400 invalid_request)")

    allowed = app.put(f"members/{member_id}/consent", {"push": True})
    expect(allowed.status == 200 and allowed.json()["consent"]["push"] is True, f"Push consent: {allowed}")
    step("the Member allows push notifications (200)")

    pushed = [push for push in test_push(member_id) if push["token"] in tokens.values()]
    expect(sorted(push["token"] for push in pushed) == sorted(tokens.values()), f"The test push: {pushed}")
    expect(all(push["data"] == {"genie_open": "profile", "tenant_id": str(TENANT_ID)} for push in pushed), f"The push's data: {pushed}")
    step("a test push reaches both phones, through FCM and APNs, opening the profile when tapped")

    signed_out = app.delete(f"members/{member_id}/devices/{android}")
    expect(signed_out.status == 204, f"Sign out on the Android phone: {signed_out}")
    latest = [push for push in test_push(member_id) if push["token"] in tokens.values()][0]
    expect(latest["token"] == tokens[iphone], f"After signing out: {latest}")
    step("after the Member signs out on the Android phone (204), the next push reaches the iPhone only")


def clients_apart(member_id: str, app: ServiceClient) -> None:
    mini_program = ServiceClient("genie-mini-program", MINI_PROGRAM_CLIENT_SECRET)
    refused = mini_program.get(f"members/{member_id}/vouchers")
    expect(refused.status == 403 and refused.json()["code"] == "vouchers_app_only", f"The mini program's Wallet: {refused}")
    step("the mini program cannot use Vouchers (403 vouchers_app_only)")

    shop = mini_program.get("rewards", {"member_id": member_id})
    expect(shop.status == 403 and shop.json()["code"] == "rewards_app_only", f"The mini program's reward shop: {shop}")
    step("nor the reward shop (403 rewards_app_only)")

    devices = mini_program.put(f"members/{member_id}/devices/fake-mini-program", {"platform": "android", "provider": "fcm", "token": "nope"})
    expect(devices.status == 403 and devices.json()["code"] == "devices_app_only", f"The mini program's devices: {devices}")
    step("nor register phones for push (403 devices_app_only)")

    events = app.post("events", {"events": []})
    expect(events.status == 403 and events.json()["code"] == "events_mini_program_only", f"The app's events: {events}")
    step("the app does not report orders itself (403 events_mini_program_only): Genie POS does")


def main() -> int:
    app = ServiceClient("genie-mobile-app", CLIENT_SECRET)
    till = ServiceClient("genie-pos", POS_CLIENT_SECRET, api="")
    phone = mobile()

    member_id, _ = sign_in(app, phone)
    account(app, phone, member_id)
    points_offers(app, member_id)
    seed_voucher()
    voucher_id = the_wallet(app, member_id)
    hold_and_release(app, member_id, voucher_id)
    order = use(app, till, member_id, voucher_id)
    give_back(app, till, member_id, order)
    reward_shop(app, till, member_id)
    push(app, member_id)
    clients_apart(member_id, app)

    print(f"Fake mobile app: all checks passed. Member {phone} ({member_id}).")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except AssertionError as failure:
        print(f"  FAIL {failure}")
        sys.exit(1)
