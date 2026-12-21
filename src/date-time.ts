import { bottomSheet } from "./bottom-sheet";
import { scheduleOptions } from "./schedule.js";

type Day = ReturnType<typeof scheduleOptions>[number];
type Option = { value: string; label: string };
const escape = (value: string) =>
  value
    .replaceAll("&", "&amp;")
    .replaceAll('"', "&quot;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;");
const itemHeight = 44;

function wheelOptions(options: Option[], value: string) {
  return options
    .map(
      (option) =>
        `<button type="button" role="option" data-wheel-value="${escape(option.value)}" aria-selected="${option.value === value}" tabindex="${option.value === value ? 0 : -1}">${escape(option.label)}</button>`,
    )
    .join("");
}

export function dateTimeSheet(
  dates: Day[],
  current: string,
  delivery: boolean,
) {
  const date =
    dates.find((day) => day.slots.some((slot) => slot.value === current)) ??
    dates[0];
  const time =
    date?.slots.find((slot) => slot.value === current) ?? date?.slots[0];
  return bottomSheet(
    `<div class="beely-time-sheet">
    <h2 id="item-title">Order ahead</h2>
    <p>Choose your ${delivery ? "delivery" : "collection"} date and time.</p>
    ${
      date && time
        ? `<div class="beely-wheels">
      <div><span id="date-wheel-label">Date</span><div class="beely-wheel" data-wheel="date" role="listbox" aria-labelledby="date-wheel-label">${wheelOptions(dates, date.value)}</div></div>
      <div><span id="time-wheel-label">Time</span><div class="beely-wheel" data-wheel="time" role="listbox" aria-labelledby="time-wheel-label">${wheelOptions(date.slots, time.value)}</div></div>
    </div>`
        : "<p>No times are available. Try another outlet.</p>"
    }
  </div>`,
    `<button type="button" class="beely-primary beely-schedule-confirm" data-action="confirm-schedule" ${time ? "" : "disabled"}>Ready to order</button>`,
    "Close order time",
  );
}

export function bindDateTimeSheet(
  root: HTMLElement,
  dates: Day[],
  update: (slot: string) => void,
) {
  const dateWheel = root.querySelector<HTMLElement>('[data-wheel="date"]');
  const timeWheel = root.querySelector<HTMLElement>('[data-wheel="time"]');
  if (!dateWheel || !timeWheel) return;
  let date =
    dates.find(
      (d) =>
        d.value ===
        dateWheel.querySelector<HTMLElement>('[aria-selected="true"]')?.dataset
          .wheelValue,
    ) ?? dates[0];
  let selected =
    date.slots.find(
      (t) =>
        t.value ===
        timeWheel.querySelector<HTMLElement>('[aria-selected="true"]')?.dataset
          .wheelValue,
    ) ?? date.slots[0];
  function connect(wheel: HTMLElement, choose: (value: string) => void) {
    let timer: ReturnType<typeof setTimeout>;
    const set = (index: number, focus = false) => {
      const next = wheel.children[index] as HTMLButtonElement | undefined;
      if (!next?.dataset.wheelValue) return;
      for (const button of wheel.querySelectorAll("button")) {
        const value = String(button === next);
        if (button.getAttribute("aria-selected") !== value) button.setAttribute("aria-selected", value);
        button.tabIndex = button === next ? 0 : -1;
      }
      choose(next.dataset.wheelValue);
      if (focus) next.focus({ preventScroll: true });
    };
    const move = (index: number) => {
      wheel.scrollTop = index * itemHeight;
      set(index, true);
    };
    wheel.addEventListener(
      "scroll",
      () => {
        clearTimeout(timer);
        const index = Math.round(wheel.scrollTop / itemHeight);
        set(index);
        timer = setTimeout(() => {
          if (wheel.isConnected) set(Math.round(wheel.scrollTop / itemHeight));
        }, 100);
      },
      { passive: true },
    );
    wheel.addEventListener("click", (event) => {
      if (!(event.target instanceof Element)) return;
      const item = event.target.closest("button");
      if (item) move(Array.from(wheel.children).indexOf(item));
    });
    wheel.addEventListener("keydown", (event) => {
      const active = Array.from(wheel.children).findIndex(
        (child) => child.getAttribute("aria-selected") === "true",
      );
      if (!["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) return;
      event.preventDefault();
      move(
        event.key === "Home"
          ? 0
          : event.key === "End"
            ? wheel.children.length - 1
            : Math.min(
                wheel.children.length - 1,
                Math.max(0, active + (event.key === "ArrowDown" ? 1 : -1)),
              ),
      );
    });
    wheel.scrollTop =
      Math.max(
        0,
        Array.from(wheel.children).findIndex(
          (child) => child.getAttribute("aria-selected") === "true",
        ),
      ) * itemHeight;
  }
  connect(timeWheel, (value) => {
    selected =
      date.slots.find((option) => option.value === value) ?? date.slots[0];
    update(selected.value);
  });
  connect(dateWheel, (value) => {
    const next = dates.find((option) => option.value === value);
    if (!next || next === date) return;
    date = next;
    selected =
      date.slots.find((option) => option.clock === selected.clock) ??
      date.slots[0];
    timeWheel.innerHTML = wheelOptions(date.slots, selected.value);
    timeWheel.scrollTop = date.slots.indexOf(selected) * itemHeight;
    update(selected.value);
  });
  update(selected.value);
}
