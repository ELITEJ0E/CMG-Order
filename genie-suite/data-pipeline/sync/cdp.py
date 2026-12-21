"""`python -m sync.cdp`: the CDP's nightly build, on its own.

Loads the CDP's databases into `raw_cdp`, then builds the CDP's marts (`dbt
build` over the CDP's project, dbt/cdp), which the CDP's Segments read (CDP
slice 8a).
The runner's `cdp build` run (runner/work.py) runs the same two halves as its
steps `load` and `build`, then the Demo data tests as its step `demo data`
(check_cdp_demo_data), which this command leaves out. Exit code 0 means the
marts were built, or the step was skipped because no CDP credentials are
configured; 1 means it failed and the last good marts stay in place.
"""

from __future__ import annotations

import logging
import sys

from sync.transform import DEMO_SELECTOR, run_dbt, run_demo_data_tests

logger = logging.getLogger(__name__)

# The CDP's warehouse (genie_cdp_warehouse), by its name: dlt's destination (cdp/pipeline.py) and dbt's target
# (dbt/profiles.yml) for the CDP, and the warehouse whose queue holds its runs (runner/warehouses.py). One shared
# database for every CDP Tenant, never placed per Tenant.
WAREHOUSE = "cdp_warehouse"


def load_cdp_raw() -> bool:
    """Load the CDP's databases into `raw_cdp`. False when no CDP credentials are configured.

    Raises when only some of the CDP's databases have credentials, or when the load fails.
    """
    from cdp import configured_credentials, load_cdp

    credentials = configured_credentials()
    if credentials is None:
        logger.info("CDP load skipped: no [sources.cdp] credentials in .dlt/secrets.toml")
        return False

    load_cdp(credentials)
    return True


def build_cdp_marts() -> None:
    """Build the CDP's marts from `raw_cdp`. dbt swaps each mart in one transaction, so a failed build leaves the
    last good marts in place. The Demo data tests are left out: the runner's `cdp build` runs them after
    (check_cdp_demo_data)."""
    run_dbt("cdp", "build", ["--exclude", DEMO_SELECTOR], target=WAREHOUSE)


def check_cdp_demo_data() -> None:
    """The CDP's Demo data tests, after its build (sync/transform.py, run_demo_data_tests)."""
    run_demo_data_tests("cdp", WAREHOUSE)


def build_cdp_layer() -> bool:
    """Load `raw_cdp` and build the CDP's marts. False when no CDP credentials are configured."""
    if not load_cdp_raw():
        return False
    build_cdp_marts()
    return True


def main() -> int:
    logging.basicConfig(level=logging.INFO, stream=sys.stderr)
    try:
        build_cdp_layer()
    except Exception as error:  # noqa: BLE001 - any failure of the step is reported the same way
        logger.error("CDP build failed: %s", error)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
