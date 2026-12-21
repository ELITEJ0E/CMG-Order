# Ask Genie ↔ AI Engine stream contract

**Status:** Draft (Laravel consumer; AI Engine producer)

**Date:** 2026-08-20 (constraints revised same day)

## Scope

This document defines how the **AI Engine** streams an **Answer** to Laravel for **Ask Genie Chat**. It does not cover how the AI Engine reads a Tenant's data: that is the [data contract](data-contract.md).

Shared terms: [`apps/dashboard/CONTEXT.md`](../../apps/dashboard/CONTEXT.md) — Question, Answer, Chat, AI Engine.

## Transport

| Item | Value |
|---|---|
| Method | `POST` |
| Path | Same as today (`AI_ENGINE_CHAT_PATH`, default `/ask`) |
| Auth | Same HS256 bearer JWT as JSON Chat (`AI_ENGINE_TENANT_BEARER_SIGNING_SECRET`) |
| Request body | Same JSON as today: `{ question, filters, conversation_id? }` |
| Stream request | `Accept: text/event-stream` |
| Stream response | `Content-Type: text/event-stream; charset=utf-8` |
| JSON fallback | `Content-Type: application/json` — existing one-shot Answer (no breaking change) |
| Timeouts | Engine should finish within Laravel job timeout (150s) and agent HTTP timeout (120s default) |

Laravel sends `Accept: text/event-stream`. If the engine responds with JSON, Laravel uses the existing complete-then-show path.

## SSE events

Each frame is a standard SSE message. Named `event:` lines are preferred; Laravel also accepts `data:` JSON with a `type` field.

### `message_start` (optional)

Sent once at the start of generation.

```json
{ "conversation_id": "conv-abc" }
```

### `token`

Append-only Answer chunk. Laravel concatenates `content` values in order.

```json
{ "content": "Sales are " }
```

Plain-text `data:` lines (no JSON) are treated as literal token text.

### `status` (optional)

Answer disposition when it differs from a normal Answer.

```json
{ "status": "answer" }
```

or

```json
{ "status": "needs_clarification" }
```

When `needs_clarification`, token chunks still form the clarification Question shown to the operator.

### `message_end`

Sent once when generation is complete.

```json
{ "conversation_id": "conv-abc", "status": "answer" }
```

`conversation_id` may also appear only on `message_start` or `message_end`.

### `error`

Fatal failure for this turn. Stream should close after this event.

```json
{ "message": "I can only answer questions about our aggregated business metrics." }
```

### Terminator

Either close the HTTP connection or send:

```
data: [DONE]
```

## Engine constraints

1. **Produce the Answer exactly as JSON** (fetch → reason → verify → unmask), then **package** that finished string as SSE `token` chunks — not raw LLM tokens. Mask restoration and number verification run on the complete Answer; flushing as-generated would leak placeholders (e.g. `OUTLET_1`) and unverified numbers. First `token` arrives after the pipeline finishes; remaining chunks may arrive quickly (“short wait, then streams fast”). Same words as the JSON `text` field; Laravel concatenates in order. Word/letter pacing is **Ask Genie UI**, not an SSE requirement.
2. **Same auth and filters** as the JSON path; bearer carries `tenant_id` and `user_id`.
3. **Keep JSON `POST /ask`** working for engines that have not shipped streaming yet. SSE only when Laravel sends `Accept: text/event-stream` and the engine streaming flag is on.
4. On HTTP error (4xx/5xx), return a normal HTTP error body (not SSE).

## JSON fallback (unchanged)

```json
{
  "status": "answer",
  "text": "Sales are up 12%.",
  "conversation_id": "conv-abc"
}
```

`status` values: `answer`, `needs_clarification`, `error`. Clarification uses `question` instead of `text`. Errors use `message`.

## Laravel consumer behaviour

1. Queue worker opens a streaming `POST` to the AI Engine.
2. On each token, Laravel **throttles** writes (~200 ms) to the pending `ChatbotMessage.content` row.
3. Browser watches `GET /ask/stream` (20 s SSE windows, EventSource reconnect). Laravel emits `delta` events with `{ id, content }` snapshots from the DB.
4. When the Answer is complete, Laravel marks the message `complete` and emits `resolved`; the UI reloads authoritative Chat props.

## Test fixture

Shared recorded stream for both repos: [`apps/dashboard/tests/fixtures/ai-engine-stream.sse`](../../apps/dashboard/tests/fixtures/ai-engine-stream.sse). Update together when the event schema changes.

## Rollout

1. AI Engine ships SSE behind a flag; JSON remains default until Laravel sends `Accept: text/event-stream`.
2. Laravel ships delta UI and throttled DB writes; works with JSON fallback (operator sees thinking, then full Answer).
3. Joint staging: bearer, `conversation_id`, `needs_clarification`, errors, and partial tokens.

## Paired work

| Repo | Owner action |
|---|---|
| genie-suite (Laravel) | Consume SSE; `/ask/stream` deltas; Ask Genie UI |
| ai-engine | Produce SSE on `POST /ask` when `Accept: text/event-stream` |

Link paired tickets and reference this document version in both PRs.
