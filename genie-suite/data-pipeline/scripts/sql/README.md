# Generated SQL replay artifacts

`reshape_hh_order_clocks.sql` is written by:

```bash
uv run python scripts/reshape_hh_order_clocks.py --write-sql
# or
uv run python scripts/reshape_hh_order_clocks.py --apply
```

Use the file to replay the same clock updates on POS `eios_transaction.txn_order` after
applying them in the warehouse. See `docs/HH_EIOS_SEED_SUBSTITUTES.md` (Order hour-of-day reshape).

`reshape_hh_order_members.sql` is written by:

```bash
uv run python scripts/reshape_hh_order_members.py --write-sql
# or
uv run python scripts/reshape_hh_order_members.py --apply
```

Use the file to replay the same member identity updates on POS `eios_transaction.txn_order`
and `eios_transaction.mst_customer` after applying them in the warehouse. See
`docs/HH_EIOS_SEED_SUBSTITUTES.md` (Order member identity reshape).
