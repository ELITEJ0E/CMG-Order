import { closeControl } from "./controls";

export function bottomSheet(content: string, footer: string) {
  return `<div class="modal-backdrop beely-item-backdrop" data-action="backdrop">
    <div class="dialog beely-item-sheet" role="dialog" aria-modal="true" aria-labelledby="item-title">
      <div class="beely-sheet-top" data-sheet-handle><span aria-hidden="true"></span>${closeControl("Close item details")}</div>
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
  if (previous && !next && !reducedMotion.matches) {
    previous.classList.remove("modal-backdrop");
    previous.classList.add("beely-sheet-exit");
    previous.inert = true;
    previous.setAttribute("aria-hidden", "true");
    root.append(previous);
    previous
      .animate([{ opacity: 1 }, { opacity: 0 }], {
        duration: 230,
        fill: "forwards",
      })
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
  if (!previous && !reducedMotion.matches) {
    next.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 250, easing });
    panel.animate(
      [{ transform: "translateY(100%)" }, { transform: "translateY(0)" }],
      { duration: 360, easing },
    );
  }
  let start: number | undefined;
  handle.addEventListener("pointerdown", (event) => {
    if (
      !event.isPrimary ||
      event.button !== 0 ||
      event.pointerType === "mouse" ||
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
