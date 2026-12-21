# ANA-004 AI analytics assistant

Ask Genie is the assistant at `/ask`. An empty Chat shows a prompt and a composer. Sending a Question calls the external AI Engine, which this run does not do.

## Sub-features

- `ana-004-open` opens Ask Genie from the sidebar and from `/ask`.
- `ana-004-composer` shows the empty-state prompt, the question field, and Send.

## How to get to it (user POV)

- Choose `Ask Genie` in the sidebar. That link sits under the domain links.
- Open `/ask` while signed in.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.
- Do not type a Question, do not click a suggestion, and do not choose Send.

- **Sidebar entry.** Choose `Ask Genie`. Run `browser_click` on the link named `Ask Genie`, then `browser_wait_for` with `text` `Ask a question…`. The top-bar `h1.midfi-top-title` reads `Ask Genie`.
- **Empty state.** Run `browser_snapshot`. The snapshot contains the prompt `Ask about sales, outlets, margin or campaigns` and a button named `Send`.
- **Composer.** The textbox placeholder is `Ask a question…`. The switch accessible name is `Use Genie API`. Its adjacent text is `Genie API` or `TEST mock`. Leave the switch where the page loaded it.
- **Direct entry.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/ask`. The same `h1` reads `Ask Genie` and the placeholder `Ask a question…` is present.
- **Proof.** Capture the empty Chat. Run `browser_snapshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-004/ask.aria.txt` and `browser_take_screenshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-004/ask.png`, `scale` `css`, and `fullPage` true. Both show `Ask Genie` and `Ask a question…`.

## Gotchas

- A sent Question is not this proof. The AI Engine is outside this repo. `TEST mock` still submits a turn inside the page. Do not flip it and do not send.
- The empty state has its own heading `Ask Genie` inside the page, separate from the top-bar `h1`. Either heading satisfies the title check when both are present.
- If this tenant already has messages in the active chat, the empty prompt is hidden. The top-bar title, the placeholder `Ask a question…`, and `Send` still show. Do not send a message to clear the chat.
- Genie Insights on the other pages is a different surface. Refreshing insights is ANA-006.
