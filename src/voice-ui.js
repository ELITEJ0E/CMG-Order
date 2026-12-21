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
  dialog.className = "dialog voice-dialog voice-live-sheet";
  dialog.setAttribute("aria-labelledby", "voice-title");
  dialog.innerHTML =
    '<div class="dialog-content">' +
    closeControl("Close voice ordering") +
    '<div class="dialog-kicker">' +
    e(brand) +
    ' · MENU ASSISTANT</div><h2 id="voice-title" class="dialog-title">Say what you’d like.</h2><p class="dialog-desc">Speak a dish name, quantity and extras. Complete orders are added automatically.</p><div class="voice-controls"><button type="button" id="voice-mic" class="primary-button">' +
    mic +
    ' Start listening</button><label for="voice-lang">Speech language <select id="voice-lang"><option value="en-MY">English (Malaysia)</option><option value="ms-MY">Bahasa Melayu</option><option value="zh-CN">Mandarin</option><option value="en-US">English (US)</option></select></label></div><p id="voice-status" class="voice-help" role="status">' +
    (Recognition
      ? "Your browser may send audio to its speech provider. This app does not record or store audio."
      : "Microphone transcription is unavailable in this browser. You can type your order below.") +
    '</p><div class="voice-wave" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div><label><input type="checkbox" id="voice-tts" checked> Spoken feedback</label><form id="voice-form"><label for="voice-text">Transcript or typed order</label><textarea id="voice-text" maxlength="360" rows="3" placeholder="Example: Two ' +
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
  let stream, audio, frame, pending = null, closed = false;
  function speak(message) {
    status.textContent = message;
    if (!$("#voice-tts").checked || !window.speechSynthesis || !window.SpeechSynthesisUtterance) return;
    const utterance = new SpeechSynthesisUtterance(message);
    utterance.lang = "en-MY";
    window.speechSynthesis.cancel();
    window.speechSynthesis.speak(utterance);
  }
  async function meter() {
    try {
      if (stream) return;
      const captured = await navigator.mediaDevices.getUserMedia({audio:true});
      if (closed || !listening) { captured.getTracks().forEach(t=>t.stop()); return; }
      stream = captured;
      audio = new (window.AudioContext || window.webkitAudioContext)();
      const analyser = audio.createAnalyser(); analyser.fftSize=128;
      audio.createMediaStreamSource(stream).connect(analyser);
      const bins = new Uint8Array(analyser.frequencyBinCount);
      const bars = [...dialog.querySelectorAll(".voice-wave i")];
      const tick = () => { analyser.getByteFrequencyData(bins); bars.forEach((bar,i)=>bar.style.transform=`scaleY(${.12 + .88*bins[i]/255})`); frame=requestAnimationFrame(tick); }; tick();
    } catch {}
  }
  function stopMeter(){ cancelAnimationFrame(frame); stream?.getTracks().forEach(t=>t.stop()); stream=null; audio?.close().catch(()=>{}); audio=null; dialog.querySelectorAll(".voice-wave i").forEach(b=>b.style.transform="scaleY(.12)"); }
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
  const parse = (automatic = false) => {
    raw = input.value;
    if (!raw.trim()) {
      rows = [];
      draw(["Say or type an order first."]);
      return;
    }
    const parsed = voiceSuggestions(raw, products);
    if (automatic && pending && !parsed.suggestions.length) {
      const combined = voiceSuggestions(pending + " " + raw, products);
      if (combined.suggestions.length && combined.warnings.length === 0) { parsed.suggestions = combined.suggestions; parsed.warnings = []; }
    }
    rows = parsed.suggestions;
    draw(parsed.warnings);
    if (!automatic) return;
    if (rows.length && !parsed.warnings.length && rows.every(r=>!r.missing.length && !r.needsReview)) {
      if (add(rows)) { speak("Added " + rows.map(r=>r.qty+" "+r.name).join(", ") + " to your cart."); pending=null; rows=[]; result.replaceChildren(); input.value=""; }
      else speak("Please check your cart and try again.");
    } else if (rows.length === 1 && rows[0].missing.length && !parsed.warnings.length) {
      pending = raw; speak("Please choose " + rows[0].missing.join(" and ") + ". Say your choice or tap Edit.");
    } else if (rows.length === 1) { speak("Please review the options for " + rows[0].name + "."); }
    else speak("I could not match that order. Please try a menu item name.");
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
      window.speechSynthesis?.cancel();
      recognition = new Recognition();
      recognition.lang = $("#voice-lang").value;
      recognition.interimResults = true;
      recognition.continuous = false;
      recognition.maxAlternatives = 1;
      recognition.onstart = () => {
        listening = true;
        dialog.classList.add("voice-listening"); meter();
        micButton.innerHTML = mic + " Stop microphone";
        status.textContent =
          "Listening. Say the item name, quantity and extras.";
      };
      recognition.onend = () => {
        listening = false;
        dialog.classList.remove("voice-listening"); stopMeter();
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
        const live = Array.from(event.results).map(r=>r[0]?.transcript || "").join(" ");
        input.value = live.slice(0,360);
        if (!Array.from(event.results).every(r=>r.isFinal)) return;
        const transcript = Array.from(event.results)
          .filter((x) => x.isFinal !== false)
          .map((r) => r[0]?.transcript)
          .filter(Boolean)
          .join(" ");
        if (transcript) {
          input.value = transcript.slice(0, 360);
          status.textContent =
            "Transcript ready. Check it before adding to your basket.";
          parse(true);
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
      closed = true; stopMeter(); window.speechSynthesis?.cancel();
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
  if (Recognition) micButton.click();
}
