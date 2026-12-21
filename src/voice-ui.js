import { closeControl } from "./controls.ts";
import { voiceSuggestions } from "./voice-parser.js";
const e = (s) =>
  String(s ?? "").replace(
    /[&<>"']/g,
    (c) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        c
      ],
  );
const mic =
  '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3m-3 0h6"/></svg>';
export const voiceButton = () =>
  '<button aria-label="Order by voice" class="quiet-button voice-entry" data-action="voice-order">' +
  mic +
  " Order by voice</button>";
export function openVoice({ products, brand, add, review, price }) {
  const Recognition =
    window.SpeechRecognition || window.webkitSpeechRecognition;
  const dialog = document.createElement("dialog");
  dialog.className = "dialog voice-dialog";
  dialog.setAttribute("aria-labelledby", "voice-title");
  dialog.innerHTML =
    '<div class="dialog-content">' +
    closeControl("Close voice ordering") +
    '<div class="dialog-kicker">' +
    e(brand) +
    ' · MENU ASSISTANT</div><h2 id="voice-title" class="dialog-title">Say what you’d like.</h2><p class="dialog-desc">Describe your order, then check the items and options before adding them to your basket.</p><div class="voice-controls"><button type="button" id="voice-mic" class="primary-button">' +
    mic +
    ' Start microphone</button><label for="voice-lang">Speech language <select id="voice-lang"><option value="en-MY">English (Malaysia)</option><option value="en-US">English (US)</option></select></label></div><p id="voice-status" class="voice-help" role="status">' +
    (Recognition
      ? "Your browser may send audio to its speech provider. This app does not record or store audio."
      : "Microphone transcription is unavailable in this browser. You can type your order below.") +
    '</p><form id="voice-form"><label for="voice-text">Transcript or typed order</label><textarea id="voice-text" maxlength="360" rows="3" placeholder="Example: Two ' +
    e(
      products.find((p) => p.id === "f03")?.name?.toLowerCase() ||
        products[0]?.name?.toLowerCase() ||
        "items",
    ) +
    '"></textarea><button type="submit" class="secondary-button">Find menu items</button></form><div id="voice-result" class="voice-result"></div></div>';
  document.body.append(dialog);
  const $ = (s) => dialog.querySelector(s),
    input = $("#voice-text"),
    micButton = $("#voice-mic"),
    status = $("#voice-status"),
    result = $("#voice-result");
  micButton.disabled = !Recognition;
  let recognition,
    rows = [],
    raw = "",
    listening = false;
  const amounts = new Intl.NumberFormat("en-MY", {
    style: "currency",
    currency: "MYR",
  });
  const productFor = (id) => products.find((p) => p.id === id);
  function draw(warnings = []) {
    result.innerHTML =
      warnings
        .map((w) => '<p class="voice-warning">' + e(w) + "</p>")
        .join("") +
      rows
        .map((r, i) => {
          const p = productFor(r.id),
            choices = (p.options || []).flatMap((g) =>
              g.choices
                .filter((c) => r.options[g.id]?.includes(c.id))
                .map((c) => c.name),
            );
          return (
            '<article class="voice-item"><div><strong>' +
            r.qty +
            " × " +
            e(r.name) +
            "</strong><small>" +
            e(choices.join(" · ") || "No options selected") +
            "</small>" +
            (r.missing.length
              ? "<small>Still needed: " + e(r.missing.join(", ")) + "</small>"
              : "") +
            "<small>" +
            e(amounts.format(price(p, r.options) * r.qty)) +
            (r.missing.length ? " before required choices" : "") +
            '</small></div><button type="button" class="secondary-button" data-review="' +
            i +
            '">Edit</button></article>'
          );
        })
        .join("") +
      (rows.length
        ? '<button type="button" id="voice-add" class="primary-button full"' +
          (warnings.length ||
          rows.some((r) => r.missing.length || r.needsReview)
            ? " disabled"
            : "") +
          ">Add " +
          rows.reduce((n, r) => n + r.qty, 0) +
          " to basket</button>"
        : "");
  }
  const parse = () => {
    raw = input.value;
    if (!raw.trim()) {
      rows = [];
      draw(["Say or type an order first."]);
      return;
    }
    const parsed = voiceSuggestions(raw, products);
    rows = parsed.suggestions;
    draw(parsed.warnings);
  };
  input.addEventListener("input", () => {
    rows = [];
    result.replaceChildren();
  });
  $("#voice-form").addEventListener("submit", (event) => {
    event.preventDefault();
    parse();
  });
  dialog.querySelector(".dialog-close").onclick = () => dialog.close();
  result.addEventListener("click", (event) => {
    const edit = event.target.closest("[data-review]");
    if (edit && raw === input.value) {
      const row = rows[Number(edit.dataset.review)];
      if (row) {
        dialog.close();
        review(row);
      }
    } else if (
      event.target.id === "voice-add" &&
      !event.target.disabled &&
      raw === input.value &&
      rows.length
    ) {
      if (add(rows)) dialog.close();
      else {
        status.textContent =
          "Check your basket and menu choices before trying again.";
      }
    }
  });
  micButton.addEventListener("click", () => {
    if (listening) {
      recognition?.stop();
      return;
    }
    try {
      recognition = new Recognition();
      recognition.lang = $("#voice-lang").value;
      recognition.interimResults = false;
      recognition.continuous = false;
      recognition.maxAlternatives = 1;
      recognition.onstart = () => {
        listening = true;
        micButton.innerHTML = mic + " Stop microphone";
        status.textContent =
          "Listening. Say the item name, quantity and extras.";
      };
      recognition.onend = () => {
        listening = false;
        micButton.innerHTML = mic + " Start microphone";
      };
      recognition.onerror = (event) => {
        status.textContent =
          event.error === "not-allowed"
            ? "Microphone permission was denied. Type your order instead."
            : "Speech transcription could not finish. Try again or type your order.";
      };
      recognition.onresult = (event) => {
        if (!dialog.open) return;
        const transcript = Array.from(event.results)
          .filter((x) => x.isFinal !== false)
          .map((r) => r[0]?.transcript)
          .filter(Boolean)
          .join(" ");
        if (transcript) {
          input.value = transcript.slice(0, 360);
          status.textContent =
            "Transcript ready. Check it before adding to your basket.";
          parse();
        }
      };
      recognition.start();
    } catch {
      status.textContent =
        "Could not start the microphone. You can still type your order.";
    }
  });
  dialog.addEventListener(
    "close",
    () => {
      if (recognition) {
        recognition.onresult = null;
        recognition.onerror = null;
        try {
          recognition.abort();
        } catch {}
      }
      dialog.remove();
    },
    { once: true },
  );
  dialog.showModal();
}
