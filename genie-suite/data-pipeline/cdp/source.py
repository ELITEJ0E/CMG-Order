"""The CDP's databases, loaded into `raw_cdp` for the CDP's Segments and Campaign Results (CDP slices 8a, 8a2, 8c, 11
and 13g; K3: each message's fate on SMS, push and WhatsApp).

Every CDP Tenant is in one load: each row carries its own `tenant_id`, so the
load is not an entry in each `tenants/<slug>.toml`. The CDP is not a Dashboard
data source.

Personal data stays in the CDP (ADR-022): every column is listed, so names,
phone, email, gender and notes, and any column the CDP adds later, are never
read. `tests/test_cdp_source.py` fails if a personal column is listed. The full
birthday is loaded, and the marts expose its month only. Whether a Member's
profile is complete is loaded as the Customer API's own computed column,
`profile_complete` (slice 13g, D20), never the fields it is computed from.
"""

from __future__ import annotations

from collections.abc import Iterator
from dataclasses import dataclass
from typing import Any

import dlt
import pendulum
import sqlalchemy as sa
from dlt.extract import DltResource
from dlt.sources.sql_database import sql_table

# Re-read changes from the last hour on every run, so a row whose transaction
# committed after the previous run read its table is not missed.
LOOKBACK_SECONDS = 3_600
# The same for a table whose cursor is its `id`: a later id can commit first.
LOOKBACK_IDS = 1_000
# The same for whom a points offer reached, whose cursor is its Offer Issue's id. Issues are few, an hour's are far
# fewer than this, and each re-read brings every Member the issue reached, so it looks back by fewer ids.
LOOKBACK_ISSUES = 100

# Columns that hold personal data. None may ever be listed in CDP_TABLES. A delivery address's street and postcode
# (CDP HITL 11) are a Member's home or work.
PERSONAL_COLUMNS = frozenset(
    {"phone", "first_name", "last_name", "email", "gender", "notes", "pos_staff_id", "line1", "line2", "postcode"}
)

# Tables that hold nothing but personal data, never loaded: a Member's delivery addresses (CDP HITL 11), and an
# anonymised Member's personal data (CDP HITL 10b, ADR-043).
PERSONAL_TABLES = frozenset({"member_addresses", "anonymised_members"})


# The schema each CDP database keeps its tables in, by its key under [sources.cdp]: the CDP has no `public` schema
# (ADR-038). The same names are the connections' `search_path` in apps/cdp/config/database.php.
SCHEMAS = {"customer": "cdp_customer", "cdp": "cdp_app"}


@dataclass(frozen=True)
class CdpTable:
    """One CDP table: the database it is in (a key under [sources.cdp] in secrets.toml) and how it loads."""

    name: str
    database: str
    columns: tuple[str, ...]
    # `merge` on `id`, re-reading the rows written in the lookback so none is missed, or `replace` with no cursor for a
    # table updated without an `updated_at`.
    write_disposition: str
    # When the row was last written, by the CDP's clock: `updated_at`, or for a row never updated, when it was
    # inserted. Never a business time, which can be days before the row arrives (an order captured offline). `id`
    # where the table has no such column.
    cursor: str | None
    # A condition on the rows to load, in SQL, or None for every row.
    where: str | None = None
    # What a row merges on. A cursor that is part of it is an ascending id, re-read `id_lookback` ids back.
    primary_key: tuple[str, ...] = ("id",)
    id_lookback: int = LOOKBACK_IDS
    # Raise it to load the table in full once more, from its first row: when a column is added to or renamed in rows
    # that may never change again, so the cursor would never re-read them. dlt keeps a cursor's state per resource, and
    # the resource's name carries this number, so the next load starts a new cursor; merging on the key makes the
    # reload idempotent.
    reload: int = 0

    @property
    def schema(self) -> str:
        return SCHEMAS[self.database]

    @property
    def resource_name(self) -> str:
        return self.name if self.reload == 0 else f"{self.name}__reload_{self.reload}"


CDP_TABLES: tuple[CdpTable, ...] = (
    CdpTable(
        "members",
        "customer",
        (
            "id",
            "tenant_id",
            "join_source",
            "joined_outlet_id",
            "birthday",
            "created_at",
            "updated_at",
            "deleted_at",
            # Computed by the Customer API's database from the profile's fields (slice 13g, D20): stored, so a
            # Member's edit that changes it also moves `updated_at`.
            "profile_complete",
        ),
        "merge",
        "updated_at",
        # Slice 13g added profile_complete to Members who may never be edited again.
        reload=1,
    ),
    CdpTable(
        "member_consents",
        "customer",
        ("id", "tenant_id", "member_id", "channel", "granted", "source", "outlet_id", "recorded_at"),
        # `recorded_at` is when the customer consented, which is the order's time for an offline capture.
        "merge",
        "id",
    ),
    CdpTable(
        "pos_orders",
        "customer",
        (
            "id",
            "tenant_id",
            "pos_order_id",
            "member_id",
            "order_version",
            "outlet_id",
            "business_date",
            "completed_at",
            "channel",
            "order_type",
            "gross",
            "promotion_discount",
            "voucher_discount",
            "collected",
            "cash_voucher_paid",
            "refunded",
            "currency",
            "captured_offline",
            "voided_at",
            "created_at",
            "updated_at",
        ),
        "merge",
        "updated_at",
    ),
    # An order's lines (CDP hi-fi Ordering Habits' Frequently Bought Together, HITL 3 group A, A4): the item each line
    # sold, never its prices. A newer version of an order deletes its lines and inserts its own, with new ids, so they
    # load by `id`; the old lines stay in raw_cdp, and the staging model keeps only those of the order's current
    # `order_version`.
    CdpTable(
        "pos_order_lines",
        "customer",
        (
            "id",
            "tenant_id",
            "pos_order_id",
            "order_version",
            "position",
            "item_id",
            "category_id",
            "combo_id",
            "qty",
        ),
        "merge",
        "id",
    ),
    # How each order was paid (CDP v1.1 gaps W6, a Member's Preferred Payment): the method and amount of each payment,
    # never the provider or the voucher reservation. Like an order's lines, a newer version deletes the order's
    # payments and inserts its own, so they load by `id` and the staging model keeps the current `order_version`'s.
    CdpTable(
        "pos_order_payments",
        "customer",
        ("id", "tenant_id", "pos_order_id", "order_version", "position", "method", "amount"),
        "merge",
        "id",
    ),
    # Loyalty (CDP slice 8a2, D14). Not `note` (free text) or `user_id` on point_entries. An entry's Offer Issue is the
    # profile offer that gave it (slice 13g): `profile` entries. Its Member Voucher is the copy a Reward's exchange
    # bought (slice 13d), which tells points spent on a voucher from points taken off an order (CDP v1.1 gaps W10).
    CdpTable(
        "point_entries",
        "customer",
        (
            "id",
            "tenant_id",
            "member_id",
            "kind",
            "points",
            "balance_after",
            "pos_order_id",
            "offer_issue_id",
            "member_voucher_id",
            "recorded_at",
        ),
        "merge",
        "recorded_at",
        # CDP v1.1 gaps W10 added member_voucher_id, to entries that never change.
        reload=1,
    ),
    CdpTable(
        "member_tier_changes",
        "customer",
        ("id", "tenant_id", "member_id", "from_tier", "to_tier", "reason", "recorded_at"),
        "merge",
        "recorded_at",
    ),
    # The days a Member used the mobile app or the mini program (CDP HITL 14, group D2): Member IDs only, each row
    # written once, so `recorded_at` is its cursor.
    CdpTable(
        "member_app_days",
        "customer",
        ("id", "tenant_id", "member_id", "client", "used_on", "recorded_at"),
        "merge",
        "recorded_at",
    ),
    # A lot's `remaining` falls as points are spent or expire, and it has no `updated_at`, so the lots with points
    # left are loaded in full each time. Only they can still expire.
    CdpTable(
        "point_lots",
        "customer",
        ("id", "tenant_id", "member_id", "remaining", "expires_on"),
        "replace",
        None,
        where="remaining > 0",
    ),
    # Segment membership history (CDP slice 8c), from the CDP's own database: Member IDs only. A run never changes; a
    # membership changes once, when it closes.
    CdpTable(
        "segment_runs",
        "cdp",
        ("id", "tenant_id", "segment_id", "segment_version_id", "as_of_date", "members", "entered", "exited", "ran_at"),
        "merge",
        "ran_at",
    ),
    CdpTable(
        "segment_memberships",
        "cdp",
        ("id", "tenant_id", "segment_id", "member_id", "entered_on", "entered_version_id", "exited_on", "updated_at"),
        "merge",
        "updated_at",
    ),
    # Campaign Results (CDP slice 11): which Campaign or Automation run gave each offer, the orders that used a
    # Voucher copy, and what each SMS cost. An Offer Issue (slice 13g, D9: was the Voucher Issue) records what was
    # offered and on what terms, and never changes once its transaction commits; nor does a copy, or whom a points
    # offer reached. A reservation and a Delivery do change.
    CdpTable(
        "offer_issues",
        "customer",
        (
            "id",
            "tenant_id",
            "offer",
            "voucher_id",
            "points",
            "starts_on",
            "ends_on",
            "source",
            "issue_key",
            "already_complete",
            "issued_at",
        ),
        "merge",
        "issued_at",
    ),
    CdpTable(
        "member_vouchers",
        "customer",
        ("id", "tenant_id", "offer_issue_id", "member_id", "issued_at"),
        "merge",
        "issued_at",
        # Slice 13g renamed voucher_issue_id, in copies that never change.
        reload=1,
    ),
    # Whom a points offer reached (slice 13g, D11), written with its issue: it has no id, and no time of its own.
    CdpTable(
        "offer_members",
        "customer",
        ("tenant_id", "offer_issue_id", "member_id"),
        "merge",
        "offer_issue_id",
        primary_key=("offer_issue_id", "member_id"),
        id_lookback=LOOKBACK_ISSUES,
    ),
    CdpTable(
        "reservations",
        "customer",
        # `returned_at`: a void or full refund of its order gave the copy back (slice 06b, D11).
        ("id", "tenant_id", "kind", "member_voucher_id", "pos_order_id", "discount", "status", "returned_at", "updated_at"),
        "merge",
        "updated_at",
        where="kind = 'voucher'",
        # Slice 06b added returned_at: loading every row again makes the column before the models read it.
        reload=1,
    ),
    # Test sends are no Campaign's: their messages have no Broadcast, and their Deliveries no Member. The same for push.
    CdpTable(
        "sms_messages",
        "customer",
        ("id", "tenant_id", "broadcast_id", "created_at"),
        "merge",
        "created_at",
        where="broadcast_id is not null",
    ),
    CdpTable(
        "sms_deliveries",
        "customer",
        # What became of each and when (CDP K3): Members Messaged and the 14-day credit (ADR-045) read it.
        (
            "id",
            "tenant_id",
            "sms_message_id",
            "member_id",
            "status",
            "skip_reason",
            "parts",
            "rate",
            "queued_at",
            "sent_at",
            "updated_at",
        ),
        "merge",
        "updated_at",
        where="member_id is not null",
        reload=1,
    ),
    # Push (CDP slice 9c). A device is loaded without its token or the app's own ID for the phone: the warehouse needs
    # only whether a Member has an active one (D17). Its `updated_at`, like a Delivery's, is kept by the database.
    CdpTable(
        "push_devices",
        "customer",
        ("id", "tenant_id", "member_id", "platform", "provider", "last_active_at", "inactive_at", "inactive_reason", "updated_at"),
        "merge",
        "updated_at",
    ),
    CdpTable(
        "push_messages",
        "customer",
        ("id", "tenant_id", "broadcast_id", "created_at"),
        "merge",
        "created_at",
        where="broadcast_id is not null",
    ),
    CdpTable(
        "push_deliveries",
        "customer",
        (
            "id",
            "tenant_id",
            "push_message_id",
            "member_id",
            "status",
            "skip_reason",
            "fallback_sms",
            "queued_at",
            "sent_at",
            "updated_at",
        ),
        "merge",
        "updated_at",
        where="member_id is not null",
        reload=1,
    ),
    # WhatsApp (CDP K2b, K3): each Broadcast's message and each Member's Delivery, its fate and, once delivered, its
    # rate. Not the template's text, nor Meta's words for a failure.
    CdpTable(
        "whatsapp_messages",
        "customer",
        ("id", "tenant_id", "broadcast_id", "created_at"),
        "merge",
        "created_at",
        where="broadcast_id is not null",
    ),
    CdpTable(
        "whatsapp_deliveries",
        "customer",
        (
            "id",
            "tenant_id",
            "whatsapp_message_id",
            "member_id",
            "status",
            "skip_reason",
            "failure_reason",
            "rate",
            "queued_at",
            "sent_at",
            "updated_at",
        ),
        "merge",
        "updated_at",
        where="member_id is not null",
    ),
    CdpTable(
        "broadcasts",
        "cdp",
        # A Campaign's Broadcast is scheduled, then sent (CDP slice 10b): it changes after it is written.
        ("id", "tenant_id", "campaign_id", "automation_run_id", "offer_issue_id", "sent_at", "updated_at"),
        "merge",
        "updated_at",
        # Slice 13g renamed voucher_issue_id, in Broadcasts sent long ago.
        reload=1,
    ),
    CdpTable(
        "automation_runs",
        "cdp",
        ("id", "tenant_id", "automation_id", "created_at"),
        "merge",
        "created_at",
    ),
    CdpTable(
        "cost_settings",
        "cdp",
        ("id", "tenant_id", "food_cost_percent", "updated_at"),
        "merge",
        "updated_at",
    ),
)

# The tables a Demo Tenant's reset empties in `raw_cdp` (runner/work.py, `cdp reset_tenant`): the warehouse's copies of
# the rows the CDP's own reset deletes (apps/cdp DemoTenantSeeder: its Members, their consents, its POS Orders with
# their lines and payments, and its Segment memberships). The load merges and never deletes, so the reset deletes them
# here too, or the reseeded Tenant's marts would keep the old Members and orders. Every other table stays: a Demo writes
# no rows to most, and the rest hold Tenant rows the CDP keeps (segment_runs, broadcasts, cost_settings, …), loaded by
# cursors that would never bring them back. Each is a CdpTable with a `tenant_id` (tests/test_cdp_source.py).
CDP_RESET_TABLES = (
    "members",
    "member_consents",
    "pos_orders",
    "pos_order_lines",
    "pos_order_payments",
    "segment_memberships",
)


class CdpCredentialsIncomplete(RuntimeError):
    """Some of the CDP's databases have credentials and some do not.

    A deployment mistake, not a Dashboard without the CDP, so the step fails rather than skipping the CDP's marts.
    """


def credentials_path(database: str) -> str:
    return f"sources.cdp.{database}.credentials"


def configured_credentials() -> dict[str, Any] | None:
    """The credentials of each CDP database the tables need, or None when none is configured.

    A Dashboard deployed without the CDP has none, and the CDP step is skipped. Some but not all is refused, so a
    missing database fails the step loudly instead of skipping the CDP's marts.
    """
    credentials: dict[str, Any] = {}
    for database in sorted({table.database for table in CDP_TABLES}):
        value = dlt.secrets.get(credentials_path(database))
        if value:
            credentials[database] = value
    if not credentials:
        return None
    missing = sorted({table.database for table in CDP_TABLES} - credentials.keys())
    if missing:
        raise CdpCredentialsIncomplete(
            "No credentials for the CDP's " + ", ".join(f"[{credentials_path(name)}]" for name in missing)
        )
    return credentials


def _incremental(table: CdpTable) -> Any:
    if table.cursor is None:
        return None
    if table.cursor in table.primary_key:
        return dlt.sources.incremental(table.cursor, initial_value=0, lag=float(table.id_lookback))
    return dlt.sources.incremental(
        table.cursor,
        initial_value=pendulum.datetime(1970, 1, 1, tz="UTC"),
        lag=float(LOOKBACK_SECONDS),
    )


def build_table_resource(table: CdpTable, credentials: Any) -> DltResource:
    resource = sql_table(
        credentials=credentials,
        schema=table.schema,
        table=table.name,
        included_columns=list(table.columns),
        write_disposition=table.write_disposition,
        primary_key=list(table.primary_key),
        incremental=_incremental(table),
        query_adapter_callback=_only_where(table.where) if table.where else None,
        table_adapter_callback=_nullable_columns,
        defer_table_reflect=True,
    )
    if table.reload == 0:
        return resource
    return resource.with_name(table.resource_name).apply_hints(table_name=table.name)


def build_empty_table_resource(table: CdpTable, credentials: Any) -> DltResource:
    """The table's columns, reflected as its load reflects them, and no rows.

    dlt creates a table only once rows reach it, and the CDP's staging views read every table, so the CDP step fails
    on a CDP that has never had, say, a push. The table this creates takes the rows of a later load as it is. The
    resource has its own name, so it never touches the load's cursor.
    """
    reflected = sql_table(
        credentials=credentials,
        schema=table.schema,
        table=table.name,
        included_columns=list(table.columns),
        table_adapter_callback=_nullable_columns,
    )
    return dlt.resource(
        [dlt.mark.materialize_table_schema()],
        name=f"{table.name}__empty",
        table_name=table.name,
        columns=reflected.columns,
        primary_key=list(table.primary_key),
        write_disposition=table.write_disposition,
    )


def _nullable_columns(table: sa.Table) -> sa.Table:
    """Loads every column as nullable: `raw_cdp` is a copy, and a NOT NULL column the CDP adds to a table already
    loaded could not be added to it as NOT NULL (CDP slice 11). The CDP's own constraints still hold its data."""
    for column in table.columns:
        column.nullable = True
    return table


def _only_where(condition: str) -> Any:
    def adapt(query: Any, _table: Any) -> Any:
        return query.where(sa.text(condition))

    return adapt


def build_cdp_source(credentials: dict[str, Any]) -> Any:
    @dlt.source(name="cdp")
    def cdp() -> Iterator[DltResource]:
        for table in CDP_TABLES:
            yield build_table_resource(table, credentials[table.database])

    return cdp()
