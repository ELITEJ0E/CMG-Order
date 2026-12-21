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

export function animateSheet(
  previous: HTMLElement | null,
  next: HTMLElement | null,
  root: HTMLElement,
  close: () => void,
) {
  if (previous === next) return;
  if (previous && !reducedMotion.matches) {
    previous.classList.remove("modal-backdrop");
    previous.classList.add("beely-sheet-exit");
    previous.inert = true;
    previous.setAttribute("aria-hidden", "true");
    root.append(previous);
    previous
      .animate(
        [
          { backgroundColor: "rgb(22 20 25 / .44)" },
          { backgroundColor: "transparent" },
        ],
        {
          duration: 230,
          fill: "forwards",
        },
      )
      .finished.then(
        () => previous.remove(),
        () => previous.remove(),
      );
    previous
      .querySelector(".beely-item-sheet")
      ?.animate(
        [{ transform: "translateY(0)" }, { transform: "translateY(100%)" }],
        { duration: 230, easing: "ease-in", fill: "forwards" },
      );
  }
  if (!next) return;
  const panel = next.querySelector<HTMLElement>(".beely-item-sheet");
  const handle = next.querySelector<HTMLElement>("[data-sheet-handle]");
  if (!panel || !handle) return;
  if (!reducedMotion.matches) {
    panel.style.transform = "translateY(100%)";
    next.style.backgroundColor = "transparent";
    requestAnimationFrame(() =>
      requestAnimationFrame(() => {
        if (!next.isConnected || next.classList.contains("beely-sheet-exit"))
          return;
        panel.style.removeProperty("transform");
        next.style.removeProperty("background-color");
        next.animate(
          [
            { backgroundColor: "transparent" },
            { backgroundColor: "rgb(22 20 25 / .44)" },
          ],
          { duration: 280, easing },
        );
        panel.animate(
          [{ transform: "translateY(100%)" }, { transform: "translateY(0)" }],
          { duration: 380, easing },
        );
      }),
    );
  }
  let start: number | undefined;
  handle.addEventListener("pointerdown", (event) => {
    if (
      !event.isPrimary ||
      event.button !== 0 ||
      !(event.target instanceof Element) ||
      event.target.closest("button")
    )
      return;
    start = event.clientY;
    handle.setPointerCapture(event.pointerId);
  });
  handle.addEventListener("pointermove", (event) => {
    if (start !== undefined && !reducedMotion.matches)
      panel.style.transform = `translateY(${Math.max(0, event.clientY - start)}px)`;
  });
  handle.addEventListener("pointerup", (event) => {
    if (start === undefined) return;
    const distance = event.clientY - start;
    start = undefined;
    if (distance > 72) {
      close();
    } else {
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
    panel.style.removeProperty("transform");
  });
}
