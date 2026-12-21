"""The runner: claims queued runs one at a time, runs each in a process of its own, and keeps the queues honest.

It serves several warehouses, each with its own queue (runner/warehouses.py), over a connection to each, signed in as
the warehouse's transform. Each loop it first does its housekeeping in every warehouse:
- fails running runs whose heartbeat stopped (a crashed runner), or that outlived their timeout;
- gives up queued runs that waited longer than the queue allows;
- refuses queued runs it won't run there: a product or Tenant this install doesn't have, another product's run, a
  Dashboard Tenant whose file names another warehouse, or a reset of a Tenant that is not a Demo Tenant;
- queues the warehouse's nightly when it is due (runner/nightly.py).

A warehouse that can't be reached is skipped and tried again next loop; the others carry on. The Tenants' placements
are read from their files when the runner starts, which every deploy does.

Then, when idle, it claims the oldest queued run across the warehouses and starts `python -m runner.child` for it
(runner/child.py), which does the work and records each step and the outcome in the run's warehouse. While that process lives, the runner touches the run's heartbeat. Past
the run's timeout it stops the process (its whole process group) and fails the run. A process that exits without
settling its run (a crash) fails it too. Stopping the runner (SIGTERM, Ctrl-C) stops the run's process and fails the
run, which is not run again.
"""

from __future__ import annotations

import logging
import os
import signal
import socket
import subprocess
import sys
import threading
import time
import uuid
from collections.abc import Callable, Mapping, Sequence
from datetime import date, datetime, timezone
from pathlib import Path
from typing import Protocol

import psycopg2
from psycopg2.extensions import connection as Connection

from runner import runs
from runner.nightly import due_night, queue_nightly
from runner.settings import Settings
from runner.warehouses import Warehouse
from runner.work import Run, demo_tenant_refusal

logger = logging.getLogger(__name__)

PIPELINE_DIR = Path(__file__).resolve().parent.parent
STOP_GRACE_SECONDS = 10


class Child(Protocol):
    """What the runner needs of a run's process: subprocess.Popen has it."""

    pid: int
    returncode: int | None

    def wait(self, timeout: float | None = None) -> int: ...

    def poll(self) -> int | None: ...


Spawn = Callable[[Run, str], Child]


def spawn_child(run: Run, runner: str) -> subprocess.Popen[bytes]:
    """`python -m runner.child <warehouse> <run> <runner>`, in data-pipeline/ (dlt reads .dlt/ from there), in its own session,
    so a timeout can stop it and anything it started, and Ctrl-C reaches only the runner."""
    return subprocess.Popen(
        [sys.executable, "-m", "runner.child", str(run.warehouse), str(run.id), runner],
        cwd=PIPELINE_DIR,
        start_new_session=True,
    )


def stop_child(child: Child) -> None:
    """SIGTERM to the child's process group, then SIGKILL if it hasn't gone."""
    for sig, wait in ((signal.SIGTERM, STOP_GRACE_SECONDS), (signal.SIGKILL, None)):
        try:
            os.killpg(child.pid, sig)
        except ProcessLookupError:
            return
        except PermissionError:
            # Not a process group of ours (a test's stand-in): signal the process itself.
            os.kill(child.pid, sig)
        try:
            child.wait(timeout=wait)
            return
        except subprocess.TimeoutExpired:
            continue


def runner_name() -> str:
    """This runner process, for `runs.runner`: unique per start, so a restarted runner never passes for its old self."""
    return f"{socket.gethostname()}:{os.getpid()}:{uuid.uuid4().hex[:8]}"


class Runner:
    def __init__(
        self,
        settings: Settings,
        warehouses: Sequence[Warehouse],
        connect: Callable[[Warehouse], Connection],
        placements: Mapping[int, str],
        *,
        spawn: Spawn = spawn_child,
        now: Callable[[], datetime] = lambda: datetime.now(timezone.utc),
        name: str | None = None,
    ) -> None:
        self.settings = settings
        self.warehouses = {warehouse.name: warehouse for warehouse in warehouses}
        self._connect = connect
        self._connections: dict[str, Connection] = {}
        # Each Tenant's warehouse, from the Tenants' files as they were at the start.
        self.placements = dict(placements)
        self.spawn = spawn
        self.now = now
        self.name = name or runner_name()
        self.stopping = threading.Event()
        # The night last queued in each warehouse, so a loop doesn't ask its database again.
        self._queued_nights: dict[str, date] = {}

    def connection(self, warehouse: str) -> Connection:
        connection = self._connections.get(warehouse)
        if connection is None or connection.closed:
            connection = self._connections[warehouse] = self._connect(self.warehouses[warehouse])
        return connection

    def _drop_connection(self, warehouse: str) -> None:
        connection = self._connections.pop(warehouse, None)
        if connection is not None and not connection.closed:
            connection.close()

    def _each_warehouse(self, work: Callable[[Warehouse], None]) -> None:
        """Do `work` in every warehouse; one that can't be reached is logged, and its connection dropped to try again."""
        for warehouse in self.warehouses.values():
            try:
                work(warehouse)
            except psycopg2.OperationalError as error:
                logger.warning("lost warehouse %s, retrying: %s", warehouse.name, error)
                self._drop_connection(warehouse.name)

    def tenants_in(self, warehouse: Warehouse) -> list[int]:
        """The installed Tenants whose files place them in the warehouse."""
        if warehouse.product != "dashboard":
            return []
        return sorted(t for t in self.settings.tenants if self.placements.get(t) == warehouse.name)

    def refusal(self, warehouse: Warehouse, product: str, kind: str, tenant_id: int | None) -> str | None:
        """Why a run queued in the warehouse won't run there, or None when it will."""
        if product not in self.settings.products:
            return f"Product {product} is not installed here (PIPELINE_PRODUCTS)."
        if product != warehouse.product:
            return f"Warehouse {warehouse.name} holds {warehouse.product} runs, not {product}'s."
        demo = demo_tenant_refusal(kind, tenant_id)
        if demo is not None:
            return demo
        if tenant_id is None:
            return None
        if tenant_id not in self.settings.tenants:
            return f"Tenant {tenant_id} is not installed here (PIPELINE_TENANTS)."
        if product == "cdp":
            return None  # the CDP's runs, a Tenant's too, work in its one warehouse, wherever the Tenant's file puts it
        placed = self.placements.get(tenant_id)
        if placed != warehouse.name:
            return f"Tenant {tenant_id} is in warehouse {placed} (tenants/*.toml), not {warehouse.name}."
        return None

    def housekeeping(self) -> None:
        self._each_warehouse(self._housekeeping)

    def _housekeeping(self, warehouse: Warehouse) -> None:
        connection = self.connection(warehouse.name)
        settings = self.settings
        where = warehouse.name
        for run_id in runs.fail_stuck(connection, settings.stale_seconds):
            logger.warning("run %s in %s failed: its runner stopped, or it outlived its timeout", run_id, where)
        for run_id in runs.expire_queued(connection, settings.max_wait_seconds):
            logger.warning("run %s in %s given up: it waited in the queue too long", run_id, where)
        def reason(product: str, kind: str, tenant_id: int | None) -> str | None:
            return self.refusal(warehouse, product, kind, tenant_id)

        for run_id in runs.refuse(connection, reason):
            logger.warning("run %s in %s refused: it can't run there", run_id, where)
        if settings.nightly_at is not None:
            night = due_night(self.now(), settings.nightly_at, settings.timezone)
            if night is not None and self._queued_nights.get(where) != night:
                queue_nightly(connection, night, warehouse, self.tenants_in(warehouse))
                self._queued_nights[where] = night

    def claim(self) -> Run | None:
        """Claim the oldest queued run across the warehouses that have one to run now."""
        candidates: list[tuple[datetime, int, str]] = []

        def look(warehouse: Warehouse) -> None:
            found = runs.next_queued(self.connection(warehouse.name), self.settings.products)
            if found is not None:
                candidates.append((*found, warehouse.name))

        self._each_warehouse(look)
        for _, _, where in sorted(candidates):
            try:
                run = runs.claim_next(
                    self.connection(where), self.settings.products, self.name, self.settings.timeout_for, where
                )
            except psycopg2.OperationalError as error:
                logger.warning("lost warehouse %s, retrying: %s", where, error)
                self._drop_connection(where)
                continue
            if run is not None:
                return run
        return None

    def run_once(self) -> Run | None:
        """Housekeeping, then claim and run the next run. The run, or None when there was nothing to run."""
        self.housekeeping()
        run = self.claim()
        if run is not None:
            self.supervise(run)
        return run

    def supervise(self, run: Run) -> None:
        logger.info(
            "run %s: %s %s%s in %s",
            run.id,
            run.product,
            run.kind,
            f" for Tenant {run.tenant_id}" if run.tenant_id else "",
            run.warehouse,
        )
        try:
            child = self.spawn(run, self.name)
        except OSError as error:
            self._settle_failed(run, f"The runner could not start the run's process: {error}")
            return

        timeout = run.timeout_seconds or self.settings.timeout_for(run.kind)
        deadline = time.monotonic() + timeout
        while True:
            try:
                code = child.wait(timeout=min(self.settings.heartbeat_seconds, max(deadline - time.monotonic(), 0.05)))
                break
            except subprocess.TimeoutExpired:
                pass
            if self.stopping.is_set():
                stop_child(child)
                self._settle_failed(run, "The runner stopped while the run was running.")
                return
            if time.monotonic() >= deadline:
                stop_child(child)
                self._settle_failed(run, f"Timed out after {timeout} seconds.")
                logger.warning("run %s timed out after %s seconds", run.id, timeout)
                return
            self._beat(run)

        # The run's process settles the run itself; one that exited without doing so crashed.
        if self._settle_failed(run, f"The run's process exited with code {code} before it finished."):
            logger.warning("run %s: its process exited with code %s before it finished", run.id, code)
        else:
            logger.info("run %s finished", run.id)

    def _beat(self, run: Run) -> None:
        where = str(run.warehouse)
        try:
            runs.touch(self.connection(where), run.id, self.name)
        except psycopg2.OperationalError as error:
            logger.warning("heartbeat for run %s failed, retrying: %s", run.id, error)
            self._drop_connection(where)
        # A long run must not hold up the stuck-run check or the nightly, in its warehouse or the others.
        self.housekeeping()

    def _settle_failed(self, run: Run, error: str) -> bool:
        where = str(run.warehouse)
        for attempt in range(3):
            try:
                return runs.fail(self.connection(where), run.id, self.name, error)
            except psycopg2.OperationalError as db_error:
                logger.warning("could not record run %s's failure, retrying: %s", run.id, db_error)
                self._drop_connection(where)
                time.sleep(2**attempt)
        return False

    def serve(self) -> None:
        """Run until stopped."""
        logger.info(
            "runner %s: products %s, Tenants %s, warehouses %s, nightly %s",
            self.name,
            ",".join(sorted(self.settings.products)),
            ",".join(map(str, sorted(self.settings.tenants))) or "none",
            ",".join(self.warehouses) or "none",
            f"at {self.settings.nightly_at:%H:%M} {self.settings.timezone}" if self.settings.nightly_at else "off",
        )
        while not self.stopping.is_set():
            ran = self.run_once()
            if ran is None:
                self.stopping.wait(self.settings.poll_seconds)
        for warehouse in list(self._connections):
            self._drop_connection(warehouse)
        logger.info("runner %s stopped", self.name)
