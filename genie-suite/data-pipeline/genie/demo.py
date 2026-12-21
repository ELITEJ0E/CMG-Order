"""Reading a Demo Tenant: the directory tools/tenant-generator writes (format `genie.demo-tenant`, plan.md in
docs/plans/tenant-generator/, "Demo Tenant format v0.1").

The genie source reads a Demo's files until Genie orders have a real origin (the Back Office, the CDP or the POS:
undecided); only this module and the Tenant setting `demo_directory` are the Demo's. It checks what the format's own
reader checks before a byte is loaded (tools/tenant-generator/core/src/Format/Manifest.php):

- `manifest.json`'s `format` is `genie.demo-tenant` and its `format_version` has the reader's major version;
- each file the manifest lists has its sha256 and, where it counts them, its rows.

Any other failure (a missing directory, a file the manifest doesn't list) names the file and the command, from the
Registry (demo-tenants.yaml at the repo root), that generates the Demo again. No PHP is called.
"""

from __future__ import annotations

import hashlib
import json
import re
from collections.abc import Iterator
from dataclasses import dataclass
from pathlib import Path, PurePosixPath
from typing import Any

FORMAT = "genie.demo-tenant"
FORMAT_VERSION = "0.1"
MANIFEST = "manifest.json"

# The repo root: the folder above data-pipeline/. A Tenant's `demo_directory` is relative to it, and the Registry is
# at its top.
REPO_ROOT = Path(__file__).resolve().parent.parent.parent
REGISTRY = REPO_ROOT / "demo-tenants.yaml"
GENERATOR = "php tools/tenant-generator/tenant-generator"

_VERSION = re.compile(r"(\d+)\.(\d+)")
_SHA256 = re.compile(r"[0-9a-f]{64}")


class InvalidDemoTenant(ValueError):
    """A Demo Tenant's directory can't be read: nothing of it is loaded."""


def generate_command(directory: Path, *, registry: Path = REGISTRY) -> str:
    """The command, run from the repo root, that generates the Demo in `directory` again: its Registry entry's, when
    the directory is `.demo-tenants/<name>` and the Registry names it (RegistryEntry::generateCommand)."""
    import yaml

    name = directory.name
    try:
        entries = yaml.safe_load(registry.read_text(encoding="utf-8")) or {}
    except (OSError, yaml.YAMLError):
        entries = {}
    entry = entries.get(name) if isinstance(entries, dict) else None
    if not isinstance(entry, dict):
        return f"{GENERATOR} generate ... --out={directory} (no entry {name!r} in {registry.name})"
    return (
        f"{GENERATOR} generate --archetype={entry.get('archetype')} --seed={entry.get('random_seed')} "
        f"--anchor={entry.get('anchor')} --days={entry.get('days')} --out=.demo-tenants/{name} --force"
    )


def readable_version(version: object) -> bool:
    """Whether a reader of FORMAT_VERSION reads `version`: any minor version of its own major (FormatVersion.php)."""
    match = _VERSION.fullmatch(version) if isinstance(version, str) else None
    return match is not None and match.group(1) == FORMAT_VERSION.split(".")[0]


@dataclass(frozen=True)
class DemoTenant:
    """A Demo Tenant whose manifest and file hashes were checked (open_demo)."""

    directory: Path
    manifest: dict[str, Any]

    def path(self, file: str) -> Path:
        return self.directory / self.manifest["files"][file]["path"]

    def objects(self, file: str) -> Iterator[dict[str, Any]]:
        """Each line of a JSONL file the manifest lists, as an object, streamed."""
        path = self.path(file)
        with path.open(encoding="utf-8") as handle:
            for number, line in enumerate(handle, start=1):
                try:
                    value = json.loads(line)
                except json.JSONDecodeError as error:
                    raise self._invalid(f"{path.name}:{number} is not JSON ({error})") from error
                if not isinstance(value, dict):
                    raise self._invalid(f"{path.name}:{number} is not a JSON object")
                yield value

    def outlets(self) -> Iterator[dict[str, Any]]:
        return self.objects("outlets")

    def menu_items(self) -> Iterator[dict[str, Any]]:
        return self.objects("menu_items")

    def orders(self) -> Iterator[dict[str, Any]]:
        return self.objects("orders")

    def _invalid(self, problem: str) -> InvalidDemoTenant:
        return invalid(self.directory, problem)


def invalid(directory: Path, problem: str) -> InvalidDemoTenant:
    return InvalidDemoTenant(
        f"Demo Tenant {directory}: {problem}. Generate it again, from the repo root: {generate_command(directory)}"
    )


def open_demo(directory: Path | str) -> DemoTenant:
    """The Demo Tenant in `directory`, after checking its manifest, and each listed file's sha256 and row count.

    Raises InvalidDemoTenant, naming the file and the command that generates the Demo again.
    """
    directory = Path(directory)
    manifest_path = directory / MANIFEST
    if not directory.is_dir():
        raise invalid(directory, "no such directory")
    if not manifest_path.is_file():
        raise invalid(directory, f"no {MANIFEST}")
    try:
        manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    except json.JSONDecodeError as error:
        raise invalid(directory, f"{MANIFEST} is not JSON ({error})") from error
    if not isinstance(manifest, dict):
        raise invalid(directory, f"{MANIFEST} is not a JSON object")
    if manifest.get("format") != FORMAT:
        raise invalid(directory, f"{MANIFEST}: format must be {FORMAT!r}, got {manifest.get('format')!r}")
    if not readable_version(manifest.get("format_version")):
        raise invalid(
            directory,
            f"{MANIFEST}: format_version {manifest.get('format_version')!r} can't be read by a reader of format "
            f"{FORMAT_VERSION} (only the same major version)",
        )

    files = manifest.get("files")
    if not isinstance(files, dict):
        raise invalid(directory, f"{MANIFEST} lists no files")
    for required in ("outlets", "menu_items", "orders"):
        if required not in files:
            raise invalid(directory, f"{MANIFEST} lists no {required} file")
    for name, entry in files.items():
        _check_file(directory, name, entry)
    return DemoTenant(directory, manifest)


def _check_file(directory: Path, name: str, entry: object) -> None:
    if not isinstance(entry, dict):
        raise invalid(directory, f"{MANIFEST}: files.{name} is not an object")
    relative = entry.get("path")
    sha256 = entry.get("sha256")
    if not isinstance(relative, str) or PurePosixPath(relative).name != relative or relative in ("", ".", ".."):
        raise invalid(directory, f"{MANIFEST}: files.{name}.path must be a file name in the directory, got {relative!r}")
    if not isinstance(sha256, str) or not _SHA256.fullmatch(sha256):
        raise invalid(directory, f"{MANIFEST}: files.{name}.sha256 is not a sha256")
    path = directory / relative
    if not path.is_file():
        raise invalid(directory, f"no {relative}, which {MANIFEST} lists")

    digest = hashlib.sha256()
    lines = 0
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1 << 20), b""):
            digest.update(chunk)
            lines += chunk.count(b"\n")
    if digest.hexdigest() != sha256:
        raise invalid(directory, f"{relative} does not match its sha256 in {MANIFEST}: it was changed after generation")
    rows = entry.get("rows")
    if rows is not None and rows != lines:
        raise invalid(directory, f"{relative} has {lines} rows, but {MANIFEST} counts {rows}")
