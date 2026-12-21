# Saved releases

What each version of the terminal app sends the backend, saved so the backend can replay it (docs/plans/pos/plan.md,
"Deployment", D6). A release's commands are the app's own: each `SyncCommand.toPayload()` inside the
`CommandEnvelope.of(...).toJson()` that `SyncOutbox.submit` writes. The backend must accept every saved release it still
supports, so it ships before the app (the plan's "How it deploys").

## Layout

- `<version>/manifest.json`: `version` (pubspec.yaml's), `build` (the commit it was saved at), `captured_on`, `runs` (the
  files in the order to replay), `types` (the command types the runs hold, sorted).
- `<version>/runs/<NN>-<name>.json`: `{ "description", "commands": [envelope...], "flags": [code...] }`. Each run starts
  from an empty outlet and is valid on its own; replay a run's commands in order, and never mix runs. `flags` are the
  flag codes the run raises (the app's reducers raise none, so a replay raising one is a difference).
- A saved version never changes. When the app's commands change, bump `version` in apps/pos-terminal/pubspec.yaml and run
  `tool/save-release`; it stops on a version already saved whose content would differ.

## Placeholders

Ids the server makes are placeholders in the saved JSON, as strings that are a whole value. The replay swaps each for the
id in its test world (the Hungry House catalogue, `PosDemo::CATALOG`), by code:

| Placeholder | Replaced by |
|---|---|
| `{{staff}}`, `{{manager}}` | the cashier and the outlet manager |
| `{{member}}` | a member the world's CDP offers |
| `{{outlet}}`, `{{counter}}`, `{{device}}` | the outlet, the counter and the device that sends |
| `{{item:BUR-001}}`, `{{category:SIDES}}` | the item or category with that code |
| `{{group:MOD-002}}`, `{{option:MOD-002-01}}` | the modifier group or option with that code |
| `{{discount:SENIOR-10}}` | the discount with that code |
| `{{table:T1}}` | the table of that name |
| `{{today}}` | the business date the replay runs on (every `business_date`, and the dates the runs hold) |
| `{{now}}` | the `occurred_at` of every command (one instant per replay) |

Everything else is fixed: command ids are `0193d000-0000-7000-8000-<counter>`, entity ids `0193b000-…` (a run's number
inside), the receipt tokens unique per order.
