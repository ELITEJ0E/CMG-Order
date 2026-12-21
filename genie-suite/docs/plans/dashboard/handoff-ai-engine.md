# Dashboard: AI Engine handoff (Ask Beely and Today's Brief)

Ask Beely wired to AI Engine 2.0 and the Daily Business Brief on My Dashboard. Built on `feature/chatbot`, now on `main` (branch and worktree deleted 2026-11-18). Last updated 2026-11-18; what is left to build is in [backlog.md](backlog.md). How the AI Engine reads the Dashboard's data: [`docs/ai-engine/`](../../ai-engine/README.md).

## Sources

- AI Engine: `http://192.0.2.37:8099`, OpenAPI "Genie AI Engine" v2.0 at `/openapi.json` (`/ask`, `/business-brief/generate`; `/investigator/investigate` is there too, not called). The spec changes without a version bump (see 2026-11-18 below). Called with a Laravel-minted HS256 Tenant JWT (`GenieAgentBearer`).
- "20261111 - Today's Brief + Ask Beely Guidelines v1.0.html" (docs/plans/dashboard/reference/, local only): how the brief and answers read; a card answer is a Point, 2–3 reasons, 2–3 Evidence rows and one either/or Follow-up.
- Hi-fi prototype v1.2 (same folder): the Beely poses and the top bar's Ask Beely button.

## Where it stands

On main (merged and pushed as fb626f06, 2026-11-16, which also took feature/dashboard to 81603167):

- 6462aa62 `/ask` takes a Daily Business Brief attachment (`BriefAttachment`), as AI Engine 2.0. Not wired into the chat panel yet.
- 1252d739 the brief's tables: `daily_brief_api_calls`, `daily_briefs`, `daily_brief_items` (`GenieDailyBriefRecorder`).
- a1374285 Generate: `POST /daily-brief` has the engine write the Tenant's brief now on the `daily-brief` queue (`GenieDailyBriefs`, `WriteDailyBrief`). Demo only (`GENIE_DAILY_BRIEF_DEMO`).
- db174432, 4caa5c79 Today's Brief (`components/dashboard/TodaysBrief.vue`): headline, as many items as fit, Show N more, Ask Beely; the demo pill pages through sample briefs (`brief-samples.ts`), Generate on the Live brief.
- 462e982b `/ask` sends the engine the filters the page shows; 1927d1ca Beely's pleased (top bar hover) and attentive (empty panel) poses; 78f19443 Pint.

After the merge (on feature/chatbot only, rebased onto feature/dashboard fbd6c320, not pushed):

- b42b871d card answers kept: `AskAnswerData::parseEngine()` reads the engine's `answer` (StructuredAnswer) from the JSON reply or from any SSE event (the engine puts it on `message_end`); `AskEvidenceLinks` matches each Evidence name to one of the Tenant's outlets (`source_outlet_id`) or items (`source_product_code`), exact and case-insensitive, unique matches only; stored in `chatbot_messages.answer` (jsonb, migration 2026_11_16_000001), returned by `GET /ask/chat` as `messages[].answer`.
- 68befdd5 the card in the panel: `components/ask/AskAnswerCard.vue` (status pill, Point, reasons, Evidence rows), `AskMentions.ts` (every Evidence name in the sentences links), `AskFollowUp.vue` (question, two choices asked as the next question, ×), `lib/ask-answer.ts`. Names open the Dashboard's slide-ins (`?preview=outlet:<id>` / `item:<code>`).
- 4ab8757b Esc in a dialog over the tool panel (a slide-in, New Chat) closes only that dialog.
- 87871145 Generate opens a dialog (`GenerateBriefDialog.vue`) to pick the closing date, today or earlier (`GenerateDailyBriefRequest`), starting at `ask_genie.daily_brief.demo_closing_date` (`GENIE_DAILY_BRIEF_DEMO_CLOSING_DATE`, default 2026-10-22: the mock data's last full day, 23 Oct is partial). `GenieDailyBriefs::request()` without a date keeps the last trading day, for briefs written after each Sync.
- aad5cfa6 Today's Brief shows the brief written last, whatever day it is from (`DailyBrief::latestFor()` by `created_at`, index migration 2026_11_16_000002).
- 15ef162a the top bar's Ask Beely button goes while its panel is open (v1.2 `.u1-dd.ask[open] > summary`); the panel's × closes it.
- f822456f the start screen's three questions (now, where, trend) follow the time of day, as guidelines §3.0: before opening, during trading, after close (`TradingPhase`, `StarterQuestions`). The phase comes from `ask_genie.starters` opens_at/closes_at (`GENIE_TRADING_OPENS_AT` 10:00, `GENIE_TRADING_CLOSES_AT` 22:00) in the business time zone; opening time counts as trading, closing time as after close. The questions show on a new chat only, not under replies. With `GENIE_ASK_STARTERS_DEMO` a dashed Demo pill over the line under the panel's head (out of the chat, on a new chat only) picks the phase (`AskStartersDemo.vue`, `POST /ask/starters`), kept in the cache per user, not the session (a slower request begun before the pick would save the old session back).

## Findings about the engine (2026-11-16)

- `/ask` finishes the whole answer before it sends anything; the SSE stream replays it at once (every event arrived at the same instant). Streaming gives no speed, the token chunks are cosmetic. Calling `/ask` with `Accept: application/json` would drop the stream path (`GenieAgentClient::streamChat`, the delta writes in `GenieChatSession::fulfil`); discussed, not decided.
- The card rides on `message_end` as `answer` from call #100 on (14:28 that day); earlier calls carried only `conversation_id` and `status`. A clarification (`needs_clarification`) has no card.
- Evidence can miss names the sentences mention (the user's reference reply named USJ Taipan and 1 Utama New Wing but listed Nilai and JB City Square); only listed names link. Later replies listed what they named.
- To ask the engine team: an id on each Evidence item (outlet id / product code) instead of name matching; one spelling of the status ("Favourable" on answers, "Favorable" on brief items).

## Engine spec changes (2026-11-18)

Compared with the spec of 2026-11-16 (recovered from that session's transcript; no copy is kept in the repo). Still v2.0, same three routes.

- `EvidenceItem.type` gains `metric`: `name` is the metric's label, `value` the figure formatted with its unit ("Net Sales", "RM 12,340"). Outlet and product rows keep `value` null.
- New `AnswerFilters` schema: the `period` (required) and `compare_period` an answer really used, in the shape of the request's `filters`, set by the engine's code from the tool's applied scope, not by the AI, so the Dashboard could open on that period. Nothing references it yet: `StructuredAnswer` and `AskResponse` have no field for it.
- Unchanged: the routes, the brief, the follow-up, the status spellings; no id on Evidence items yet.
- What we do with a metric row today: drop it. `EvidenceKind::fromEngine()` maps only `outlet` and `product`, so `AskAnswerData::evidence()` skips it; it never reaches `chatbot_messages.answer` or the card. The raw row stays in `chatbot_api_calls.response_body`. No stored reply had one yet (latest call #108, 2026-11-16).
- Showing metric rows needs code (none of it configurable), not built, the user's call 2026-11-18: a `Metric` case in `EvidenceKind` and the regenerated types; `AskEvidenceLinks` leaves metric rows out of name matching; `AskAnswerCard.vue` draws one as a name and value without a link; a test with a metric row in `AskAnswerDataTest`. The only route with no change here is the engine putting the figure in a `why` reason instead.
- `AnswerFilters` waits for the engine to carry it on a field.

## Working notes

- Run :8003 from the worktree as one process: `SERVER_PORT=8003 APP_URL=http://localhost:8003 AI_ENGINE_DAILY_BRIEF_DEMO=true AI_ENGINE_STARTERS_DEMO=true composer run dev` in `apps/dashboard` (server, the default, daily-brief and exports listeners, pail, Vite; the `data-sync` listener went with the data pipeline's runner, 2026-11-27). Sign in as ceo@hungryhouse.com (Tenant 3).
- Every checkout shares one dev Postgres and its `jobs` table. While the main checkout's `bin/dev` runs, its workers take :8003's chat and brief jobs and run that branch's code: replies 151–159 lost their card that way and were rebuilt from `chatbot_api_calls.response_body` (scratchpad script, not committed). Stop the main `bin/dev` while testing here. `bin/dev` itself can't run from the worktree: its Portal and CDP have no `.env` or `vendor`.
- The worktree's `apps/dashboard/.env` is a symlink to the main checkout's; it makes 13 SsoSignInTest fail locally. `phpunit.xml` pins both demo flags off, so the `.env`'s demo lines don't reach the tests.
- The typescript:transform hook only fires for the main checkout; run `php artisan typescript:transform` by hand after a Data change here.
- Where a reply is kept: `chatbot_api_calls.response_body` (the raw stream, `message_end` as sent), `response_payload` (status, text, conversation id, `answer`), `chatbot_messages.answer` (the card as drawn, with keys).

## Open

- Metric Evidence rows and `AnswerFilters` (see Engine spec changes, 2026-11-18): not built.
- Keep a copy of the engine's `/openapi.json` in the repo, so the next change shows as a diff; offered 2026-11-17, not decided.
- Backlog: each Tenant's trading hours (opening and closing time, per outlet or day if the back office keeps them so) from the back office, to replace `ai_engine.starters` opens_at/closes_at. Asked for 2026-11-16; not designed.

- Attachments (built 2026-11-18): Ask Beely or an item on the Live brief opens Ask Beely with it quoted in the compose box (× removes it); sent, the copy is kept on the question (`chatbot_messages.attachment`) and goes to `/ask` as `attachment`, retries too. Not built: suggested questions written from what is attached (Guidelines §2.3); a demo sample brief is asked about in words, not attached.
- Quick replies' text isn't linked; only a card's Evidence names are.
- No MS/ZH translations for the new strings (Evidence, Close this question, the statuses, the Generate dialog).
- No daily-brief worker on staging; briefs are not yet written after each Sync.
- The Beely SVGs are an auto-trace draft.
- On a phone, Ask Beely shows twice while the panel is closed (top bar and the round button); v1.2 has only the round one. Offered, not built.
- The card shows the brief's written time; its day is only in the hover ("Written …, from …"), now that an earlier day's brief can show.

## Checks

- `php artisan test --compact tests/Feature/AskBeelyTest.php tests/Feature/AskBeelyStartersTest.php tests/Unit/AskAnswerDataTest.php tests/Feature/DailyBriefTest.php tests/Feature/DailyBriefGenerateTest.php`; `pnpm exec vitest run`; `vendor/bin/pint --dirty`; `pnpm exec eslint`, `pnpm exec vue-tsc --noEmit`.
- Browser checks in Playwright headless Chrome (`channel: 'chrome'`) at 1440, 1000 and 390: the card and its links, Esc, the Generate dialog, the top bar button, the starter questions' Demo pill.
