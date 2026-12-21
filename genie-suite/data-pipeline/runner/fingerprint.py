"""A product's fingerprint: one hash of the files its build is made from (runner/deploy.py compares them).

| Product     | Inputs, relative to data-pipeline/                                                                     |
|-------------|--------------------------------------------------------------------------------------------------------|
| `dashboard` | `dbt/dashboard/`, `dbt/shared/`, `ingestion/`, `eios/`, `eios_hh/`, `mp_api/`, `mp_db/`, `sync/run.py`, |
|             | `sync/transform.py`, `uv.lock`                                                                         |
| `cdp`       | `dbt/cdp/`, `dbt/shared/`, `cdp/`, `ingestion/loader.py`, `sync/cdp.py`, `uv.lock`                     |

That is each product's dbt project (with its `package-lock.yml`, dbt's lockfile), the shared dbt package, its load
code, and Python's lockfile. Not in it: `dbt/profiles.yml` and every `.env` and `.dlt/` file (where to connect, not what
to build), `tenants/` (which Tenants, not how), the runner itself, and tests.

Left out of each folder: what dbt writes at a project's top (`target/`, `logs/`, `dbt_packages/`) and caches
(`__pycache__/` and the like, `*.pyc`, `.DS_Store`). The hash covers each file's path relative to data-pipeline/ and its
contents, never a time or a mode, so the same files give the same fingerprint on every host and in every checkout. The
runner hashes the files in its own image, the ones its runs use (Dockerfile: `COPY . ./`), so the fingerprint is that of
the code that builds. A missing input fails loudly rather than hashing to a value no build ever had.
"""

from __future__ import annotations

import hashlib
import os
from collections.abc import Iterator, Mapping, Sequence
from pathlib import Path

PIPELINE_DIR = Path(__file__).resolve().parent.parent

SHARED_DBT = "dbt/shared"
LOCKFILE = "uv.lock"

INPUTS: Mapping[str, Sequence[str]] = {
    "dashboard": (
        "dbt/dashboard",
        SHARED_DBT,
        "ingestion",
        "eios",
        "eios_hh",
        "mp_api",
        "mp_db",
        "genie",
        "sync/run.py",
        "sync/transform.py",
        LOCKFILE,
    ),
    "cdp": ("dbt/cdp", SHARED_DBT, "cdp", "ingestion/loader.py", "sync/cdp.py", LOCKFILE),
}

# What dbt writes at the top of a project: its compiled SQL, its logs and the packages `dbt deps` installs.
BUILD_OUTPUT_DIRS = frozenset({"target", "logs", "dbt_packages"})
CACHE_DIRS = frozenset({"__pycache__", ".pytest_cache", ".mypy_cache", ".ruff_cache"})
CACHE_FILES = frozenset({".DS_Store"})
CACHE_SUFFIXES = (".pyc", ".pyo")


class MissingInput(FileNotFoundError):
    pass


def input_files(inputs: Sequence[str], root: Path = PIPELINE_DIR) -> Iterator[str]:
    """Every hashed file, as a path relative to `root` with `/`, in sorted order and each once."""
    files: set[str] = set()
    for entry in inputs:
        path = root / entry
        if path.is_file():
            files.add(entry)
        elif path.is_dir():
            files.update(_folder_files(path, root))
        else:
            raise MissingInput(f"{path} is missing: a product's fingerprint hashes it (runner/fingerprint.py).")
    yield from sorted(files)


def _folder_files(folder: Path, root: Path) -> Iterator[str]:
    for directory, subdirectories, names in os.walk(folder):
        at_top = Path(directory) == folder
        subdirectories[:] = [
            name for name in subdirectories if name not in CACHE_DIRS and not (at_top and name in BUILD_OUTPUT_DIRS)
        ]
        for name in names:
            if name in CACHE_FILES or name.endswith(CACHE_SUFFIXES):
                continue
            yield (Path(directory) / name).relative_to(root).as_posix()


def fingerprint_of(inputs: Sequence[str], root: Path = PIPELINE_DIR) -> str:
    """sha256 over each file's relative path and the sha256 of its contents."""
    digest = hashlib.sha256()
    for relative in input_files(inputs, root):
        digest.update(relative.encode())
        digest.update(b"\0")
        digest.update(hashlib.sha256((root / relative).read_bytes()).digest())
    return digest.hexdigest()


def fingerprint(product: str, root: Path = PIPELINE_DIR) -> str:
    """The product's fingerprint, from the files under `root` (data-pipeline/)."""
    return fingerprint_of(INPUTS[product], root)
