import { closeControl } from "./controls";

export function bottomSheet(
  content: string,
  footer: string,
  closeLabel = "Close item details",
) {
  return `<div class="modal-backdrop beely-item-backdrop" data-action="backdrop">
    <div class="dialog beely-item-sheet" role="dialog" aria-modal="true" aria-labelledby="item-title">
      <div class="beely-sheet-top" data-sheet-handle><span aria-hidden="true"></span>${closeControl(closeLabel)}</div>
      <div class="beely-sheet-scroll">${content}</div>
      <footer class="beely-sheet-footer">${footer}</footer>
    </div>
  </div>`;
}

const easing = "cubic-bezier(.32,.72,0,1)";
const reducedMotion = matchMedia("(prefers-reduced-motion: reduce)");
const mobileViewport = matchMedia("(max-width: 760px)");

function enterTransform(backdrop: HTMLElement) {
  if (backdrop.classList.contains("beely-checkout"))
    return "translateX(100%)";
  if (backdrop.classList.contains("beely-item-backdrop") || mobileViewport.matches)
    return "translateY(100%)";
  return "translateY(14px) scale(.985)";
}

function exitTransform(backdrop: HTMLElement) {
  if (backdrop.classList.contains("beely-checkout"))
    return "translateX(100%)";
  if (backdrop.classList.contains("beely-item-backdrop") || mobileViewport.matches)
    return "translateY(100%)";
  return "translateY(12px) scale(.985)";
}

export function animateSheet(
  previous: HTMLElement | null,
  next: HTMLElement | null,
  root: HTMLElement,
  close: () => void,
) {
  if (previous === next) return;
  if (previous?.dataset.swipeDismissed === "true") { previous.remove(); previous = null; }
  const animations: Animation[] = [];
  if (previous && !reducedMotion.matches) {
    // Preserve backdrop classes and geometry during dismissal.
    const panelBefore = previous.querySelector<HTMLElement>(".dialog");
    const from = panelBefore ? getComputedStyle(panelBefore).transform : "none";
    previous.classList.add("beely-sheet-exit");
    previous.style.zIndex = "51";
    previous.inert = true;
    previous.setAttribute("aria-hidden", "true");
    root.append(previous);
    const oldPanel = previous.querySelector<HTMLElement>(".dialog");
    animations.push(
      previous.animate([{ opacity: 1 }, { opacity: 0 }], {
        duration: 260,
        easing: "ease-in",
        fill: "forwards",
      }),
    );
    if (oldPanel) {
      oldPanel.style.animation = "none";
      animations.push(
        oldPanel.animate(
          [
            { transform: from === "none" ? "translateY(0)" : from, opacity: 1 },
            { transform: `${exitTransform(previous)} scale(1)`, opacity: 0.92 },
          ],
          {
            duration: previous.classList.contains("beely-checkout") ? 320 : 260,
            easing: "cubic-bezier(.4,0,.7,.2)",
            fill: "forwards",
          },
        ),
      );
    }
  }
  if (next && !reducedMotion.matches) {
    const panel = next.querySelector<HTMLElement>(".dialog");
    if (panel) {
      const start = enterTransform(next);
      panel.style.animation = "none";
      panel.style.transform = start;
      panel.style.opacity = "0.96";
      next.style.opacity = "0";
      requestAnimationFrame(() =>
        requestAnimationFrame(() => {
          if (!next.isConnected || next.classList.contains("beely-sheet-exit"))
            return;
          panel.style.removeProperty("transform");
          panel.style.removeProperty("opacity");
          next.style.removeProperty("opacity");
          animations.push(
            next.animate([{ opacity: 0 }, { opacity: 1 }], {
              duration: 280,
              easing,
            }),
            panel.animate(
              [
                { transform: start, opacity: 0.96 },
                { transform: "translateY(0) scale(1)", opacity: 1 },
              ],
              {
                duration: next.classList.contains("beely-checkout") ? 420 : 360,
                easing,
              },
            ),
          );
        }),
      );
    }
  }
  if (reducedMotion.matches) {
    previous?.remove();
    return;
  }
  if (previous) {
    Promise.allSettled(animations.map((animation) => animation.finished)).then(
      () => previous.remove(),
    );
  }
  if (!next) return;
  const handle = next.querySelector<HTMLElement>("[data-sheet-handle]");
  const panel = next.querySelector<HTMLElement>(".dialog");
  if (!panel || !handle) return;
  let start: number | undefined;
  let closing = false;
  let lastY = 0, lastTime = 0, velocity = 0;
  handle.addEventListener("pointerdown", (event) => {
    if (
      closing || !event.isPrimary ||
      event.button !== 0 ||
      !(event.target instanceof Element) ||
      event.target.closest("button")
    )
      return;
    panel.getAnimations().forEach(animation => animation.cancel());
    start = event.clientY;
    lastY = event.clientY; lastTime = performance.now(); velocity = 0;
    handle.setPointerCapture(event.pointerId);
  });
  handle.addEventListener("pointermove", (event) => {
    if (start !== undefined && !reducedMotion.matches) {
      const now = performance.now();
      velocity = .65 * velocity + .35 * (event.clientY - lastY) / Math.max(1, now - lastTime);
      lastY = event.clientY; lastTime = now;
      const y = Math.max(0, event.clientY - start);
      panel.style.transform = `translate3d(0,${y}px,0)`;
      next.style.setProperty("--sheet-dim", String(Math.max(0, .44 * (1-y/Math.max(panel.offsetHeight,1)))));
    }
  });
  handle.addEventListener("pointerup", (event) => {
    if (start === undefined) return;
    const distance = event.clientY - start;
    start = undefined;
    if (distance > 72 || (distance > 18 && velocity > .55 && performance.now()-lastTime < 100)) {
      closing = true;
      if (reducedMotion.matches) { close(); return; }
      // Finish the gesture on the mounted panel before changing history or DOM.
      const from = panel.style.transform || `translateY(${Math.max(0, distance)}px)`;
      const duration = Math.max(120, Math.min(280, (1 - distance / Math.max(panel.offsetHeight, 1)) * 300));
      const slide = panel.animate([{ transform: from }, { transform: "translateY(100%)" }], { duration, easing: "cubic-bezier(.22,.61,.36,1)", fill: "forwards" });
      const fade = next.animate([{ backgroundColor: getComputedStyle(next).backgroundColor, backdropFilter: getComputedStyle(next).backdropFilter }, { backgroundColor: "transparent", backdropFilter: "blur(0px)" }], { duration, easing: "ease-out", fill: "forwards" });
      Promise.allSettled([slide.finished, fade.finished]).then(() => {
        if (!next.isConnected) return;
        next.dataset.swipeDismissed = "true";
        next.style.visibility = "hidden";
        close();
      });
    } else {
      next.style.removeProperty("--sheet-dim");
      const from = panel.style.transform;
      panel.style.removeProperty("transform");
      if (from && !reducedMotion.matches)
        panel.animate([{ transform: from }, { transform: "translateY(0)" }], {
          duration: 180,
          easing,
        });
    }
  });
  handle.addEventListener("pointercancel", () => {
    start = undefined;
    if (!closing) { panel.style.removeProperty("transform"); next.style.removeProperty("--sheet-dim"); }
  });
}
