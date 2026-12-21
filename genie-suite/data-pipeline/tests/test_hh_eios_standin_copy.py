from __future__ import annotations

import importlib.util
from pathlib import Path
from typing import Any

import pytest
import sqlalchemy as sa

from eios_hh.standin import WarehouseColumn

_SCRIPT = Path(__file__).resolve().parent.parent / "scripts" / "hh_eios_standin.py"


@pytest.fixture(scope="module")
def standin_script() -> Any:
    spec = importlib.util.spec_from_file_location("hh_eios_standin_script", _SCRIPT)
    assert spec is not None and spec.loader is not None
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def test_copy_rows_inserts_in_batches_not_the_whole_table(standin_script: Any, monkeypatch: pytest.MonkeyPatch) -> None:
    """A whole table in one executemany ran SQL Server out of memory on staging (txn_order_item, 243,100 rows)."""
    warehouse = sa.create_engine("sqlite://")
    with warehouse.begin() as conn:
        conn.execute(sa.text("CREATE TABLE txn_order_item (order_item_id INTEGER)"))
        conn.execute(sa.text("INSERT INTO txn_order_item VALUES (:id)"), [{"id": i} for i in range(12)])

    inserted: list[int] = []
    monkeypatch.setattr(standin_script, "COPY_BATCH_ROWS", 5)
    monkeypatch.setattr(standin_script, "_insert", lambda conn, table_name, rows: inserted.append(len(rows)))

    with warehouse.connect() as source:
        copied = standin_script._copy_rows(
            source,
            sa.create_engine("sqlite://"),
            schema="main",
            table_name="txn_order_item",
            columns=[WarehouseColumn("order_item_id", "bigint", False)],
        )

    assert inserted == [5, 5, 2]
    assert copied == 12
