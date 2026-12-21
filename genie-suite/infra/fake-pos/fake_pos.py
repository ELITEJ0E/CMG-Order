"""A fake Genie POS backend, run against the CDP's POS API (contract: docs/plans/customer-data-platform/contracts/
genie-pos-cdp.md) to check it end to end, as CDP slice 5's design describes.

Needs running: Keycloak (docker compose -f infra/docker/docker-compose.dev.yml up keycloak), and the CDP on :8002, migrated, with a worker for each queue
connection, `database` and `customer` (`composer run dev` in apps/cdp starts all three). Uses only the standard library.

    python3 infra/fake-pos/fake_pos.py

It acts as Tenant 3, Hungry House. Each run signs up two new Members with random phones, and leaves them and their
orders (ORD-FAKE-<run>-…) in the CDP for a look at their profiles.
"""

from __future__ import annotations

import decimal
import json
import os
import random
import secrets
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

CDP = os.environ.get("FAKE_POS_CDP_URL", "http://localhost:8002") + "/api/v1"
KEYCLOAK = os.environ.get("FAKE_POS_KEYCLOAK_URL", "http://localhost:8180")
CLIENT_ID = "genie-pos"
CLIENT_SECRET = os.environ.get("FAKE_POS_CLIENT_SECRET", "dev-genie-pos-secret")
TENANT_ID = int(os.environ.get("FAKE_POS_TENANT_ID", "3"))
NOT_ENTITLED_TENANT_ID = 1000
OUTLET = "OUT-12"
STAFF = "STF-4"
PROCESSING_TIMEOUT_SECONDS = 30


class Response:
    def __init__(self, status: int, headers: dict[str, str], body: str) -> None:
        self.status = status
        self.headers = headers
        self.body = body

    def json(self) -> dict:
        return json.loads(self.body)

    def __str__(self) -> str:
        return f"{self.status} {self.body[:300]}"


class GeniePos:
    """The POS backend's side of the contract: a client credentials token, the Tenant header, and an
    Idempotency-Key on every POST."""

    def __init__(self, tenant_id: int) -> None:
        self.tenant_id = tenant_id
        self.token = self._token()

    def get(self, path: str, query: dict[str, str]) -> Response:
        return self._send("GET", f"{path}?{urllib.parse.urlencode(query)}")

    def post(self, path: str, body: dict, idempotency_key: str | None = None) -> Response:
        return self._send("POST", path, body, {"Idempotency-Key": idempotency_key or str(uuid.uuid4())})

    def _token(self) -> str:
        request = urllib.request.Request(
            f"{KEYCLOAK}/realms/genie/protocol/openid-connect/token",
            data=urllib.parse.urlencode({"grant_type": "client_credentials", "client_id": CLIENT_ID, "client_secret": CLIENT_SECRET}).encode(),
            method="POST",
        )
        with urllib.request.urlopen(request) as response:
            return json.load(response)["access_token"]

    def _send(self, method: str, path: str, body: dict | None = None, headers: dict[str, str] | None = None) -> Response:
        request = urllib.request.Request(
            f"{CDP}/{path}",
            data=None if body is None else json.dumps(body).encode(),
            headers={
                "Authorization": f"Bearer {self.token}",
                "Genie-Tenant-Id": str(self.tenant_id),
                "Genie-Request-Id": str(uuid.uuid4()),
                "Accept": "application/json",
                "Content-Type": "application/json",
                **(headers or {}),
            },
            method=method,
        )
        try:
            with urllib.request.urlopen(request) as response:
                return Response(response.status, dict(response.headers), response.read().decode())
        except urllib.error.HTTPError as error:
            return Response(error.code, dict(error.headers), error.read().decode())


def mobile() -> str:
    """A random Malaysian mobile, E.164, unlikely to be a Member yet."""
    return f"+6011{random.randint(10_000_000, 99_999_999)}"


def event(event_type: str, data: dict, event_id: str | None = None) -> dict:
    return {
        "event_id": event_id or str(uuid.uuid4()),
        "event_type": event_type,
        "event_version": 1,
        "tenant_id": str(TENANT_ID),
        "occurred_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "producer": "genie-pos",
        "data": data,
    }


def order_completed(pos_order_id: str, member: dict | None, version: int = 1, collected: int = 3180, offline: bool = False) -> dict:
    return event("OrderCompleted", {
        "pos_order_id": pos_order_id,
        "order_version": version,
        "outlet_id": OUTLET,
        "business_date": time.strftime("%Y-%m-%d"),
        "completed_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "captured_offline": offline,
        "channel": "pos",
        "order_type": "dine_in",
        "member": member,
        "lines": [{"line_id": "1", "item_id": "ITM-88", "qty": 2, "unit_price": collected // 2, "net": collected}],
        "totals": {"gross": collected, "collected": collected, "currency": "MYR"},
    })


def expect(condition: bool, message: str) -> None:
    if not condition:
        raise AssertionError(message)


def step(name: str) -> None:
    print(f"  ok  {name}")


def checkout(pos: GeniePos, phone: str) -> str:
    """At the till, online: the customer is not a Member, so the cashier signs them up, then finds them."""
    response = pos.get("members/lookup", {"phone": phone, "outlet_id": OUTLET})
    expect(response.status == 404 and response.json()["code"] == "member_not_found", f"lookup of a new phone: {response}")
    expect(response.headers.get("Content-Type") == "application/problem+json", f"problem type: {response.headers}")
    step("a token from Keycloak as genie-pos; lookup of an unknown phone is 404 member_not_found")

    # Every channel is ticked by default under the privacy notice (ADR-023); Aina asked for WhatsApp to be unticked.
    sign_up = {"phone": phone, "first_name": "Aina", "email": "aina@example.my", "outlet_id": OUTLET,
               "consent": {"sms": True, "email": True, "whatsapp": False}, "asked_by": {"pos_staff_id": STAFF}}
    key = str(uuid.uuid4())
    created = pos.post("members", sign_up, key)
    expect(created.status == 201, f"sign-up: {created}")
    member = created.json()
    # A new Member starts on the lowest tier, or has none while the Tenant's loyalty programme is off.
    programme = pos.get("loyalty/programme", {}).json()
    tier = programme["tiers"][0]["code"] if programme["status"] == "active" else None
    expect(member["first_name"] == "Aina" and member["points_balance"] == 0 and (member["tier"] or {}).get("code") == tier, f"new Member: {member}")
    expect(set(member) == {"member_id", "first_name", "tier", "points_balance", "points_held", "points_available", "points_expiring", "next_tier"}, f"POS sees too much: {member}")
    replayed = pos.post("members", sign_up, key)
    expect(replayed.status == 201 and replayed.headers.get("Idempotent-Replayed") == "true" and replayed.json() == member, f"replay: {replayed}")
    step("sign-up is 201, and the same request again replays it")

    found = pos.get("members/lookup", {"phone": phone.replace("+60", "0"), "outlet_id": OUTLET})
    expect(found.status == 200 and found.json()["member_id"] == member["member_id"], f"lookup after sign-up: {found}")
    step("lookup finds the new Member, typed as a local number")

    return member["member_id"]


def deliver_orders(pos: GeniePos, run: str, member_id: str, offline_phone: str) -> None:
    online = order_completed(f"ORD-FAKE-{run}-1", {"member_id": member_id}, version=2, collected=4200)
    offline = order_completed(f"ORD-FAKE-{run}-2", {
        "phone": offline_phone, "first_name": "Wei Ling", "consent": {"sms": True, "email": False, "whatsapp": True},
        "asked_by": {"pos_staff_id": STAFF},
    }, offline=True)
    walk_in = order_completed(f"ORD-FAKE-{run}-3", None)
    older = order_completed(f"ORD-FAKE-{run}-1", {"member_id": member_id}, version=1, collected=9999)
    voided = order_completed(f"ORD-FAKE-{run}-4", {"member_id": member_id})
    void = event("OrderVoided", {"pos_order_id": f"ORD-FAKE-{run}-4", "order_version": 2})

    batch = [online, offline, walk_in, online, older, voided, void]
    response = pos.post("events", {"events": batch})
    expect(response.status == 202, f"events: {response}")
    statuses = [result["status"] for result in response.json()["results"]]
    expect(statuses == ["accepted", "accepted", "accepted", "duplicate", "accepted", "accepted", "accepted"], f"results: {response}")
    step("a batch with an online order, an offline capture, a Walk-in, a repeat, an older version and a void is 202")

    again = pos.post("events", {"events": batch})
    expect(again.status == 202 and {r["status"] for r in again.json()["results"]} == {"duplicate"}, f"the batch again: {again}")
    step("the same batch again is all duplicates")

    bad = pos.post("events", {"events": [{**walk_in, "event_id": str(uuid.uuid4()), "tenant_id": "4"}]})
    expect(bad.status == 202 and bad.json()["results"][0]["code"] == "tenant_mismatch", f"another Tenant's event: {bad}")
    step("an event for another Tenant is rejected with tenant_mismatch")


def offline_member_signed_up(pos: GeniePos, phone: str) -> None:
    deadline = time.monotonic() + PROCESSING_TIMEOUT_SECONDS
    while True:
        found = pos.get("members/lookup", {"phone": phone, "outlet_id": OUTLET})
        if found.status == 200:
            break
        expect(time.monotonic() < deadline, f"the offline capture was not processed in {PROCESSING_TIMEOUT_SECONDS}s (is a queue worker running?): {found}")
        time.sleep(1)
    expect(found.json()["first_name"] == "Wei Ling", f"offline Member: {found}")
    step("once processed, the customer captured offline can be looked up")


def refund_takes_back(pos: GeniePos, run: str, phone: str) -> None:
    """Refunds half the Member's RM42 order: half the points it earned are taken back (CDP slice 6, P2)."""
    programme = pos.get("loyalty/programme", {}).json()
    if programme["status"] != "active":
        step("refund skipped: loyalty is off for Hungry House")
        return
    rate = decimal.Decimal(str(programme["earn"]["points_per_ringgit"])) * programme["tiers"][0]["multiplier_bp"] / 10000

    def earned(collected: int) -> int:
        return int(collected * rate / 100)

    def balance_becomes(points: int, what: str) -> None:
        deadline = time.monotonic() + PROCESSING_TIMEOUT_SECONDS
        while (balance := pos.get("members/lookup", {"phone": phone, "outlet_id": OUTLET}).json()["points_balance"]) != points:
            expect(time.monotonic() < deadline, f"{what} was not processed in {PROCESSING_TIMEOUT_SECONDS}s: {balance} points, not {points}")
            time.sleep(1)

    # The voided order's points are taken back, so only ORD-…-1's remain.
    balance_becomes(earned(4200), "The batch")
    refund = event("OrderRefunded", {"pos_order_id": f"ORD-FAKE-{run}-1", "order_version": 3,
                                     "lines": [{"line_id": "1", "qty": 1, "amount": 2100}], "refund_total": 2100})
    response = pos.post("events", {"events": [refund]})
    expect(response.status == 202 and response.json()["results"][0]["status"] == "accepted", f"refund: {response}")
    balance_becomes(earned(2100), "The refund")
    step(f"a refund of RM21 of the RM42 order takes back what it earned on it: {earned(4200)} points, now {earned(2100)}")


def not_entitled() -> None:
    response = GeniePos(NOT_ENTITLED_TENANT_ID).get("members/lookup", {"phone": mobile(), "outlet_id": OUTLET})
    expect(response.status == 403 and response.json()["code"] == "cdp_not_entitled", f"Tenant {NOT_ENTITLED_TENANT_ID}: {response}")
    step(f"Tenant {NOT_ENTITLED_TENANT_ID} (Genie, no CDP) is refused with 403 cdp_not_entitled")


def main() -> int:
    run = secrets.token_hex(3)
    pos = GeniePos(TENANT_ID)
    member_phone, offline_phone = mobile(), mobile()

    member_id = checkout(pos, member_phone)
    deliver_orders(pos, run, member_id, offline_phone)
    offline_member_signed_up(pos, offline_phone)
    refund_takes_back(pos, run, member_phone)
    not_entitled()

    print(f"Fake POS: all checks passed. Members {member_phone} and {offline_phone}, orders ORD-FAKE-{run}-1 to -4.")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except AssertionError as failure:
        print(f"  FAIL {failure}")
        sys.exit(1)
