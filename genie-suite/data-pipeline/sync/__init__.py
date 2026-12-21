"""Sync one Tenant: dlt ingestion of each of its sources, then the dbt build.

Run as `python -m sync --tenant-id <id>`. Progress is written to stdout as JSON lines
(see `sync.cli`); everything else dlt and dbt print goes to stderr.
"""
