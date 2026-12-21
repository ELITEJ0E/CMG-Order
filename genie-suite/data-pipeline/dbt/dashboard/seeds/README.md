# Malaysian postcode seed

`seed_my_postcodes.csv` is derived from [GeoNames](https://www.geonames.org/)
postal codes for Malaysia (`MY.zip`), licensed under Creative Commons
Attribution 4.0.

- Generated: 2026-07-28
- Source: https://download.geonames.org/export/zip/MY.zip
- Grain: one row per postcode (highest GeoNames accuracy kept on collision)
- `map_pane` is derived from state (Sabah / Sarawak / Labuan → `borneo`)

### Manual overrides

GeoNames lags on some newer Pos Malaysia codes. Keep these when regenerating
from `MY.zip`:

| postcode | place | coords | note |
| --- | --- | --- | --- |
| `55188` | Tun Razak Exchange | `3.142000, 101.718000` | TRX; Wikipedia/Wikidata centroid |

Regenerate with:

```bash
curl -fsSL -o /tmp/MY.zip https://download.geonames.org/export/zip/MY.zip
# then re-run the conversion in the agent session that produced this seed,
# or adapt the Python in the commit that introduced it
```
