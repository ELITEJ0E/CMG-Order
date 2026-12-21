# Slice <id>: <the plan's name for it>

<!-- The map writer's template. Start from code-index.md and the previous similar slice's map; read code only
     for the line ranges you put below. Fill every section; keep it to what the worker needs, and point to
     notes and contracts by section rather than quoting them. A UI slice covers one screen group. What the
     prototype shows stays in its page under prototype/v0.8/: link to it, don't copy it or open the HTML. -->

*The map for <id>'s worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `<apps/pos | apps/pos-terminal>`. Plan: [plan.md](./plan.md), the <id> row. Read first, and only these:*
- *[code-index.md](./code-index.md) §<n>; `notes-<earlier>.md` "For later slices";*
- *the contracts or ADR sections: <path § section>;*
- *for a UI slice: [pixel-rules.md](./pixel-rules.md) and the prototype page `prototype/v0.8/<group>.md`, which names its screenshots.*

*Keep notes in `notes-<id>.md`. After a compaction, read them and this map before any code.*

## Goal

<What a user can do once this is built, in 3–6 bullets. What later slices own instead.>

## Calls this map makes

<The decisions taken here, each with its reason. The worker records any it changes, with why.>

## For the user

<Each open question for the user, with the default the build takes meanwhile.>

## Build

| File | Lines | Change | Calls (signature) |
|---|---|---|---|
| `path` | 120–180 | … | `Foo.bar(Baz) → Qux` |

## Tests

<Test files to extend, with their helpers (from code-index.md), and the runs, their output through `| tail -n 40`:>
- `<composer test --filter X | fvm flutter test test/features/x/>`

## Goldens (UI slices)

| Golden | Reference | State to set |
|---|---|---|
| `<id>_<state>` | `reference/screens/<id>-….png` | <fixture> |

Measured against the references as pixel-rules.md says; the final measurements saved to the path in the notes.

## Expected differences from the references

<Each accepted difference, with the reason.>

## Checks before handing back

- The map's test runs, analyze or pint, the export: passing.
- Notes: "For later slices" written; the report to the coordinator at most 15 lines, pointing to the notes.
