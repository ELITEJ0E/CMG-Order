"""`python -m runner.child <warehouse> <run_id> <runner>`: one run's work, in a process of its own (runner/service.py
starts it), in the warehouse whose queue holds the run.

It signs in to that warehouse's queue as the runner does (its dbt target, runner/warehouses.py), and records on the run
itself the fingerprint it runs with (runner/fingerprint.py), each step and the outcome. Exit code
0 means the outcome is recorded, whatever it was; any other code means the process failed before recording one, and the
runner fails the run.
"""

from __future__ import annotations

import logging
import sys

from runner import runs
from runner.db import connect
from runner.fingerprint import fingerprint
from runner.settings import load_env
from runner.warehouses import credentials, named
from runner.work import Progress, RunNotActive, execute


def main(argv: list[str] | None = None) -> int:
    warehouse_name, run_id_text, runner = (sys.argv[1:] if argv is None else argv)[:3]
    run_id = int(run_id_text)
    logging.basicConfig(level=logging.INFO, stream=sys.stderr, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    load_env()

    connection = connect(credentials(named(warehouse_name)))
    try:
        run = runs.load_run(connection, run_id, runner, warehouse_name)
        if run is None:
            logging.getLogger(__name__).warning("run %s is not running for %s: nothing to do", run_id, runner)
            return 0
        if not runs.record_fingerprint(connection, run.id, runner, fingerprint(run.product)):
            return 0
        progress = Progress(lambda steps, step: runs.save_steps(connection, run.id, runner, steps, step))
        try:
            error = execute(run, progress)
        except RunNotActive:
            return 0
        if error is None:
            runs.succeed(connection, run.id, runner)
        else:
            runs.fail(connection, run.id, runner, error)
        return 0
    finally:
        connection.close()


if __name__ == "__main__":
    raise SystemExit(main())
