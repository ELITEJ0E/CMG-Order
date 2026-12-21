"""How every pipeline hands its rows to Postgres."""

# Pass to every ``pipeline.run``. dlt writes the rows to csv files and Postgres reads them with COPY, which streams
# rows with flat memory: about 20 MB for a Hungry House full history. dlt's default, insert_values, sends each file
# as one INSERT ... VALUES of up to 16 MB that Postgres parses whole, about 0.5 GB a statement, and dlt runs 20 of
# them at once: 2.8 GB, which got Postgres killed on staging (24 Nov 2026).
#
# One difference: COPY reads '' as NULL in nullable columns (dlt's COPY uses NULL '' with FORCE_NULL). dbt treats
# the two alike (nullif, coalesce or equality joins). csv can't carry binary columns; no source has any.
LOADER_FILE_FORMAT = "csv"
