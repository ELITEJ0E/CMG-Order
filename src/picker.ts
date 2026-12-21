import { controlIcon } from "./controls";

type Choice = readonly [value: string, label: string];

const escape = (value: string) =>
  value.replace(
    /[&<>"']/g,
    (character) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        character
      ] ?? character,
  );

export function picker(
  id: string,
  label: string,
  choices: readonly Choice[],
  value: string,
) {
  const selected = choices.find(([key]) => key === value) ?? choices[0];
  return `<div class="beely-picker">
    <button type="button" class="beely-picker-trigger" aria-label="${escape(label)}: ${escape(selected[1])}"
      popovertarget="${id}-options" aria-haspopup="listbox">${escape(selected[1])}${controlIcon("down", 16)}</button>
    <div class="beely-picker-options" id="${id}-options" popover role="listbox" aria-label="${escape(label)}" data-picker="${id}">
      ${choices
        .map(
          ([
            key,
            text,
          ]) => `<button type="button" role="option" data-value="${escape(key)}"
        aria-selected="${key === selected[0]}">${escape(text)}${key === selected[0] ? '<span aria-hidden="true">✓</span>' : ""}</button>`,
        )
        .join("")}
    </div>
  </div>`;
}

export function bindPickers(
  root: HTMLElement,
  choose: (name: string, value: string) => void,
) {
  const accept = (option: HTMLButtonElement) => {
    const list = option.closest<HTMLElement>("[data-picker]");
    if (!list) return;
    const trigger =
      list.parentElement?.querySelector<HTMLButtonElement>("button");
    list.hidePopover();
    choose(list.dataset.picker ?? "", option.dataset.value ?? "");
    if (trigger)
      root
        .querySelector<HTMLButtonElement>(`[popovertarget="${list.id}"]`)
        ?.focus({ preventScroll: true });
  };
  root.addEventListener(
    "beforetoggle",
    (event) => {
      const list = event.target;
      if (
        !(event instanceof ToggleEvent) ||
        event.newState !== "open" ||
        !(list instanceof HTMLElement) ||
        !list.matches("[data-picker]")
      )
        return;
      const trigger = list.parentElement?.querySelector("button");
      if (!trigger) return;
      const rect = trigger.getBoundingClientRect();
      list.style.setProperty("--picker-top", `${rect.bottom + 4}px`);
      list.style.setProperty("--picker-left", `${rect.left}px`);
      list.style.setProperty("--picker-width", `${rect.width}px`);
      list.style.setProperty(
        "--picker-bottom",
        `${innerHeight - rect.top + 4}px`,
      );
      list.classList.toggle(
        "above",
        innerHeight - rect.bottom <
          Math.min(260, list.children.length * 48 + 8),
      );
      requestAnimationFrame(() =>
        list
          .querySelector<HTMLButtonElement>('[aria-selected="true"]')
          ?.focus(),
      );
    },
    true,
  );
  root.addEventListener("click", (event) => {
    if (!(event.target instanceof Element)) return;
    const option = event.target.closest<HTMLButtonElement>(
      "[data-picker] [role=option]",
    );
    if (option) accept(option);
  });
  root.addEventListener("keydown", (event) => {
    if (!(event.target instanceof HTMLButtonElement)) return;
    const list = event.target.closest("[data-picker]");
    if (!list) return;
    if (event.key === "Escape") {
      event.stopImmediatePropagation();
      return;
    }
    if (!["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) return;
    event.preventDefault();
    const options = Array.from(
      list.querySelectorAll<HTMLButtonElement>("button"),
    );
    const index = options.indexOf(event.target);
    const next = {
      Home: 0,
      End: options.length - 1,
      ArrowDown: (index + 1) % options.length,
      ArrowUp: (index + options.length - 1) % options.length,
    }[event.key];
    if (next !== undefined) options[next]?.focus();
  });
}
