const zone = "Asia/Kuala_Lumpur";
const minute = 60000;
const day = 86400000;
const malaysiaOffset = 8 * 60 * minute;
const legacyOffsets = ["30", "60", "90", "120"];

function clockMinutes(value) {
  const match = /^(\d{1,2}):(\d{2})\s*(am|pm)?$/i.exec(value.trim());
  if (!match) return null;
  let hour = Number(match[1]);
  const min = Number(match[2]);
  if (match[3]) {
    if (hour < 1 || hour > 12) return null;
    hour = (hour % 12) + (match[3].toLowerCase() === "pm" ? 12 : 0);
  }
  return hour <= 23 && min <= 59 ? hour * 60 + min : null;
}

function windowsForDay(outlet, settings, weekday) {
  const pairs = settings?.windows?.[weekday] ?? [
    outlet.hours.split(/\s*[–—-]\s*/),
  ];
  return pairs.flatMap(([from, until]) => {
    const start = clockMinutes(from ?? "");
    const end = clockMinutes(until ?? "");
    return start === null || end === null || start === end
      ? []
      : [[start, end < start ? end + 1440 : end]];
  });
}
const timeLabel = new Intl.DateTimeFormat("en-MY", {
  hour: "numeric",
  minute: "2-digit",
  timeZone: zone,
});
const weekdayLabel = new Intl.DateTimeFormat("en", {
  weekday: "long",
  timeZone: zone,
});
const dateLabel = new Intl.DateTimeFormat("en-MY", {
  weekday: "short",
  day: "numeric",
  month: "short",
  timeZone: zone,
});

export function scheduleOptions(outlet, method, now = Date.now()) {
  const settings = outlet.scheduling?.[method];
  const interval = settings?.interval ?? 15;
  const firstInterval = settings?.firstInterval ?? interval;
  const advance = Math.min(30, settings?.days ?? 7);
  if (
    !Number.isInteger(interval) ||
    interval < 1 ||
    !Number.isInteger(firstInterval) ||
    firstInterval < 1
  )
    return [];
  const earliest =
    now +
    (settings?.prep ?? outlet.prep + (method === "delivery" ? 20 : 0)) * minute;
  const midnight =
    Math.floor((now + malaysiaOffset) / day) * day - malaysiaOffset;
  const result = [];
  for (let index = 0; index <= advance; index++) {
    const date = midnight + index * day;
    const windows = windowsForDay(outlet, settings, weekdayLabel.format(date));
    const times = new Map();
    for (const [start, end] of windows) {
      const opens = date + start * minute;
      const closes = date + end * minute;
      const rounded =
        Math.ceil((earliest - date) / (firstInterval * minute)) *
        firstInterval *
        minute;
      const first =
        index === 0
          ? Math.max(opens, date + rounded + firstInterval * minute)
          : opens;
      for (
        let at = first;
        at <= closes - interval * minute;
        at += interval * minute
      ) {
        if (at >= earliest)
          times.set(at, {
            value: new Date(at).toISOString(),
            label: timeLabel.format(at),
            clock: timeLabel.format(at),
          });
      }
    }
    const slots = [...times.values()].sort((a, b) =>
      a.value.localeCompare(b.value),
    );
    if (
      index === 0 &&
      windows.some(
        ([start, end]) =>
          now >= date + start * minute && earliest <= date + end * minute,
      )
    )
      slots.unshift({ value: "asap", label: "NOW", clock: "NOW" });
    if (slots.length)
      result.push({
        value: new Date(date + malaysiaOffset).toISOString().slice(0, 10),
        label:
          index === 0
            ? "Today"
            : index === 1
              ? "Tomorrow"
              : dateLabel.format(date),
        slots,
      });
  }
  return result;
}

export function scheduledTimestamp(slot, now = Date.now()) {
  if (legacyOffsets.includes(slot)) return now + Number(slot) * minute;
  if (
    typeof slot !== "string" ||
    !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:00\.000Z$/.test(slot)
  )
    return null;
  const at = Date.parse(slot);
  return Number.isFinite(at) && new Date(at).toISOString() === slot ? at : null;
}

export function scheduleLabel(slot, now = Date.now()) {
  if (slot === "asap" || !slot) return "As soon as possible";
  const at = scheduledTimestamp(slot, now);
  if (at === null) return "Choose order time";
  const localDay = (stamp) => Math.floor((stamp + malaysiaOffset) / day);
  const difference = localDay(at) - localDay(now);
  const label =
    difference === 0
      ? "Today"
      : difference === 1
        ? "Tomorrow"
        : dateLabel.format(at);
  return `${label}, ${timeLabel.format(at)}`;
}

export function canSchedule(outlet, method, slot, now = Date.now()) {
  if (slot === "asap" || slot == null || legacyOffsets.includes(slot))
    return true;
  return scheduleOptions(outlet, method, now).some((date) =>
    date.slots.some((time) => time.value === slot),
  );
}
