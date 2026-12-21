"""A fake Mini Program Backend, run against the CDP's consumer API (contract: docs/plans/customer-data-platform/
contracts/genie-mini-program-cdp.md, v0.12, ADR-029 to ADR-031 and ADR-033) to check it end to end.

Needs running: Keycloak (docker compose -f infra/docker/docker-compose.dev.yml up keycloak), with the `genie-mini-program` client (bin/setup adds it to a
realm imported before it existed), and the CDP on :8002, migrated, with its queue workers (`composer run dev` in
apps/cdp). Uses only the standard library.

    python3 infra/fake-pos/fake_mini_program.py

It acts as Tenant 3, Hungry House, at outlet OUT-12. The Mini Program Backend owns its orders, so the CDP sees each
only once it is completed, as a POS Event. Each run signs a new phone in, which signs it up, with the code from the
CDP's otp log (FAKE_MINI_PROGRAM_OTP_LOG), and leaves the Member and their completed orders in the CDP for a look at
their profile and points. It reads the Member's points as the till does, with Genie POS's lookup. The Member's own
account is the mobile app's (fake_mobile_app.py). Last, the Member opts out on the CDP's opt-out page, as the mini
program's "Stop marketing messages" would, so each run's Member ends with no marketing consent.

Earning and points-to-cash run only when Hungry House has loyalty and points-to-cash on (the CDP's Loyalty
settings).
"""

from __future__ import annotations

import base64
import json
import os
import pathlib
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

from fake_pos import PROCESSING_TIMEOUT_SECONDS, Response, event, expect, mobile, step

CDP = os.environ.get("FAKE_POS_CDP_URL", "http://localhost:8002") + "/api/v1"
KEYCLOAK = os.environ.get("FAKE_POS_KEYCLOAK_URL", "http://localhost:8180")
CLIENT_SECRET = os.environ.get("FAKE_MINI_PROGRAM_CLIENT_SECRET", "dev-genie-mini-program-secret")
POS_CLIENT_SECRET = os.environ.get("FAKE_POS_CLIENT_SECRET", "dev-genie-pos-secret")
TENANT_ID = int(os.environ.get("FAKE_POS_TENANT_ID", "3"))
OTP_LOG = pathlib.Path(os.environ.get("FAKE_MINI_PROGRAM_OTP_LOG", pathlib.Path(__file__).resolve().parents[2] / "apps/cdp/storage/logs/otp.log"))
DEVICE = {"Genie-Device-Id": f"fake-mini-program-{uuid.uuid4()}"}
OUTLET = "OUT-12"


class ServiceClient:
    """A service client's side of the contract: a client credentials token, the Tenant header, and an
    Idempotency-Key on every POST."""

    def __init__(self, client_id: str, secret: str, tenant_id: int = TENANT_ID, api: str = "consumer/") -> None:
        self.client_id = client_id
        self.tenant_id = tenant_id
        self.api = api
        request = urllib.request.Request(
            f"{KEYCLOAK}/realms/genie/protocol/openid-connect/token",
            data=urllib.parse.urlencode({"grant_type": "client_credentials", "client_id": client_id, "client_secret": secret}).encode(),
            method="POST",
        )
        with urllib.request.urlopen(request) as response:
            self.token = json.load(response)["access_token"]

    def get(self, path: str, query: dict[str, str] | None = None) -> Response:
        return self._send("GET", f"{self.api}{path}" + (f"?{urllib.parse.urlencode(query)}" if query else ""))

    def post(self, path: str, body: dict | None = None, idempotency_key: str | None = None, headers: dict[str, str] | None = None) -> Response:
        return self._send("POST", f"{self.api}{path}", body or {}, {"Idempotency-Key": idempotency_key or str(uuid.uuid4()), **(headers or {})})

    def delete(self, path: str) -> Response:
        return self._send("DELETE", f"{self.api}{path}")

    def patch(self, path: str, body: dict) -> Response:
        return self._send("PATCH", f"{self.api}{path}", body)

    def put(self, path: str, body: dict) -> Response:
        return self._send("PUT", f"{self.api}{path}", body)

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


def completed(order_id: str, member_id: str | None, collected: int, reservations: list[str] | None = None) -> dict:
    """The Mini Program Backend's OrderCompleted: its own UUID, the channel `mini_program`, a Member by `member_id`."""
    data = {
        "pos_order_id": order_id,
        "order_version": 1,
        "outlet_id": OUTLET,
        "business_date": time.strftime("%Y-%m-%d"),
        "completed_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "captured_offline": False,
        "channel": "mini_program",
        "order_type": "pickup",
        "member": {"member_id": member_id} if member_id else None,
        "lines": [{"line_id": "1", "item_id": "BUR-001", "qty": 1, "unit_price": collected, "net": collected}],
        "totals": {"gross": collected, "collected": collected, "currency": "MYR"},
        **({"reservations": reservations} if reservations else {}),
    }
    return {**event("OrderCompleted", data), "producer": "genie-mini-program"}


def report(app: ServiceClient, *events: dict) -> None:
    response = app.post("events", {"events": list(events)})
    expect(response.status == 202 and {r["status"] for r in response.json()["results"]} == {"accepted"}, f"Events: {response}")


def standing(till: ServiceClient, phone: str) -> dict:
    """The Member's points, as Genie POS looks them up at the till."""
    found = till.get("members/lookup", {"phone": phone, "outlet_id": OUTLET})
    expect(found.status == 200, f"Look up at the till: {found}")
    return found.json()


def until(till: ServiceClient, phone: str, done, what: str) -> dict:
    """The Member's standing once the CDP processed their order: events are processed in the background."""
    deadline = time.monotonic() + PROCESSING_TIMEOUT_SECONDS
    while not done(member := standing(till, phone)):
        expect(time.monotonic() < deadline, f"{what} was not processed in {PROCESSING_TIMEOUT_SECONDS}s (is a queue worker running?): {member}")
        time.sleep(1)
    return member


def claims(token: str) -> tuple[dict, dict]:
    """The Member Token's header and claims, unchecked: a real backend checks the signature with the CDP's keys."""
    header, payload = (json.loads(base64.urlsafe_b64decode(part + "=" * (-len(part) % 4))) for part in token.split(".")[:2])
    return header, payload


def sign_in(app: ServiceClient, phone: str) -> tuple[str, str]:
    sent = app.post("members/otp", {"phone": phone}, headers=DEVICE)
    expect(sent.status == 201 and sent.json()["sent_to"] == f"••• {phone[-4:]}", f"Ask for a code: {sent}")
    challenge = sent.json()["challenge_id"]
    body = {"challenge_id": challenge, "code": sent_code(challenge), "first_name": "Mei", "outlet_id": OUTLET, "consent": {"sms": True, "email": False, "whatsapp": True}}
    joined = app.post("members/verify", body, headers=DEVICE)
    expect(joined.status == 201 and joined.json()["member"]["first_name"] == "Mei", f"Sign in: {joined}")
    member_id = joined.json()["member"]["member_id"]
    step(f"a code sent to {phone} signs the new phone in, and up (201)")

    header, payload = claims(joined.json()["token"])
    keys = urllib.request.urlopen(f"{CDP.removesuffix('/api/v1')}/.well-known/jwks.json")
    kids = [key["kid"] for key in json.load(keys)["keys"]]
    expect(header["alg"] == "ES256" and header["kid"] in kids, f"Token header {header}, published keys {kids}")
    expect((payload["sub"], payload["aud"], payload["tenant_id"]) == (member_id, app.client_id, TENANT_ID) and "phone" not in json.dumps(payload), f"Token claims: {payload}")
    step(f"its Member Token names the Member and the Tenant, not the phone, for {(payload['exp'] - payload['iat']) // 86_400} days, with a published key")

    again = app.post("members/verify", body, headers=DEVICE)
    expect(again.status == 409 and again.json()["code"] == "otp_expired", f"The code again: {again}")
    step("the code works once (409 otp_expired after)")
    return member_id, joined.json()["token"]


def earn(app: ServiceClient, till: ServiceClient, phone: str, member_id: str) -> bool:
    """Reports a RM216.10 order for the Member, and a Walk-in's; True when the Member earned on theirs. Large enough
    that, after points-to-cash spends 100, another 100 can still be held."""
    report(app, completed(str(uuid.uuid4()), member_id, 21610), completed(str(uuid.uuid4()), None, 2320))
    if not loyalty_on(app, member_id):
        step("a completed order for the Member and a Walk-in's are accepted (202); nobody earns while loyalty is off")
        return False
    member = until(till, phone, lambda m: m["points_balance"] > 0, "The Member's order")
    step(f"a completed order for the Member and a Walk-in's are accepted (202); the Member earns {member['points_balance']} points")
    return True


def loyalty_on(app: ServiceClient, member_id: str) -> bool:
    """Whether the Tenant's loyalty programme is on. A hold of 1 point says, without holding it (not a whole unit)."""
    probe = hold(app, member_id, str(uuid.uuid4()), 1)
    return probe.json().get("code") != "loyalty_not_enabled"


def sent_code(challenge_id: str) -> str:
    """The code the CDP's log driver wrote for the challenge."""
    match = re.search(rf"OTP (\d{{6}}) for challenge {challenge_id}", OTP_LOG.read_text() if OTP_LOG.exists() else "")
    expect(match is not None, f"No code for challenge {challenge_id} in {OTP_LOG}")
    return match.group(1)


def hold(app: ServiceClient, member_id: str, order_id: str, points: int, amount_due: int = 2190) -> Response:
    """Holds the points on the order: no code, as the Member signed in with one (ADR-031)."""
    return app.post("points/reservations", {"member_id": member_id, "order_id": order_id, "outlet_id": OUTLET, "amount_due": amount_due, "points": points})


def points_to_cash(app: ServiceClient, till: ServiceClient, phone: str, member_id: str) -> None:
    order = str(uuid.uuid4())
    held = hold(app, member_id, order, 100)
    if held.status == 409 and held.json()["code"] == "points_to_cash_off":
        step("points-to-cash skipped: turn it on for Hungry House in the CDP's Loyalty settings")
        return
    reservation = held.json()
    expect(held.status == 201 and (reservation["status"], reservation["discount"], reservation["order_id"]) == ("held", 100, order), f"Hold the points: {held}")
    expect(standing(till, phone)["points_held"] == 100, "The Member's 100 points must show as held")
    step("100 points are held on a RM21.90 order in one call, with no code: a RM1.00 discount")

    # RM21.90 less RM1, and 6% SST, come to RM22.15: the Mini Program Backend's bill, not the CDP's.
    before = standing(till, phone)["points_balance"]
    report(app, completed(order, member_id, 2215, [reservation["reservation_id"]]))
    member = until(till, phone, lambda m: m["points_held"] == 0 and m["points_balance"] != before, "The discounted order")
    step(f"completing the order spends the 100 points and earns on RM22.15: {before} points, now {member['points_balance']}")

    late = hold(app, member_id, order, 100)
    expect(late.status == 409 and late.json()["code"] == "order_completed", f"Points on a completed order: {late}")
    spent = app.delete(f"points/reservations/{reservation['reservation_id']}")
    expect(spent.status == 409 and spent.json()["code"] == "reservation_spent", f"Release spent points: {spent}")
    step("a completed order takes no more points (409 order_completed), and its spent points stay spent (409)")

    # The whole bill is refunded: the order's earning is taken back, and its 100 points come back (slice 06b).
    refund = {**event("OrderRefunded", {"pos_order_id": order, "order_version": 2,
                                        "lines": [{"line_id": "1", "qty": 1, "amount": 2215}], "refund_total": 2215}),
              "producer": "genie-mini-program"}
    report(app, refund)
    until(till, phone, lambda m: m["points_balance"] == before, "The refund")
    step(f"a full refund takes back what the order earned and gives back its 100 points: {before} again")

    abandoned = str(uuid.uuid4())
    kept = hold(app, member_id, abandoned, 100).json()
    released = app.delete(f"points/reservations/{kept['reservation_id']}")
    expect(released.status == 200 and released.json()["status"] == "released", f"Release: {released}")
    again = app.delete(f"points/reservations/{kept['reservation_id']}")
    expect(again.status == 200 and standing(till, phone)["points_held"] == 0, f"Release again: {again}")
    step("points held on an abandoned order are released (200), safely again, and free to spend")


def no_account(app: ServiceClient, member_id: str) -> None:
    """The Member's own account is the mobile app's only (v0.10, R1)."""
    refused = app.get(f"members/{member_id}")
    expect(refused.status == 403 and refused.json()["code"] == "account_app_only", f"The mini program's account: {refused}")
    step("the Member's own account is the app's: the mini program gets 403 account_app_only")


def opt_out(token: str) -> None:
    """The opt-out page (v0.12, slice 9b): the mini program opens it in a new tab with a form that posts the Member
    Token, never in the URL."""

    def page(method: str, body: dict | None = None) -> tuple[int, str]:
        data = urllib.parse.urlencode(body).encode() if body is not None else None
        request = urllib.request.Request(f"{CDP.removesuffix('/api/v1')}/o", data=data, method=method)
        try:
            with urllib.request.urlopen(request) as response:
                return response.status, response.read().decode()
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode()

    status, html = page("POST", {"member_token": token})
    expect(status == 200 and "Hungry House will no longer send you marketing messages." in html, f"The opt-out page: {status}")
    again, _ = page("POST", {"member_token": token})
    expect(again == 200, f"The opt-out page again: {again}")
    step("the Member Token posted to the opt-out page stops their marketing (200), safely again")

    for method, body in (("GET", None), ("POST", {"member_token": "not-a-token"})):
        status, html = page(method, body)
        expect(status == 403 and "This link no longer works" in html, f"The opt-out page by {method} without a good token: {status}")
    step("without a good token in the body, the page changes nothing (403)")


def producers_apart(app: ServiceClient) -> None:
    till = {**completed(str(uuid.uuid4()), None, 2320), "producer": "genie-pos"}
    refused = app.post("events", {"events": [till]})
    expect(refused.status == 202 and refused.json()["results"][0]["code"] == "producer_mismatch", f"A Genie POS event: {refused}")
    step("an event from another producer is rejected with producer_mismatch")

    response = ServiceClient("genie-pos", POS_CLIENT_SECRET).post("members/otp", {"phone": mobile()}, headers=DEVICE)
    expect(response.status == 401 and response.json()["code"] == "unauthenticated", f"Genie POS on the consumer API: {response}")
    step("a Genie POS token is refused on the consumer API (401)")


def main() -> int:
    app = ServiceClient("genie-mini-program", CLIENT_SECRET)
    till = ServiceClient("genie-pos", POS_CLIENT_SECRET, api="")
    phone = mobile()

    member_id, token = sign_in(app, phone)
    earned = earn(app, till, phone, member_id)
    if earned:
        points_to_cash(app, till, phone, member_id)
    no_account(app, member_id)
    producers_apart(app)
    opt_out(token)

    print(f"Fake mini program: all checks passed. Member {phone} ({member_id}).")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except AssertionError as failure:
        print(f"  FAIL {failure}")
        sys.exit(1)
