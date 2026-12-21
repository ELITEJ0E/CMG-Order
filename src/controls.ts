const paths = {
  check: "m5 12 4 4L19 6",
  down: "m6 9 6 6 6-6",
  back: "m15 6-6 6 6 6",
  next: "m9 6 6 6-6 6",
  close: "M6 6l12 12M18 6 6 18",
  arrow: "M4 12h15m-6-6 6 6-6 6",
} as const;

export function controlIcon(name: keyof typeof paths, size = 20) {
  return `<svg class="beely-control-icon" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="${paths[name]}"/></svg>`;
}

export function closeControl(label = "Close") {
  return `<button type="button" class="dialog-close" data-action="close" aria-label="${label}">${controlIcon("close")}</button>`;
}

export function arrowLabel(label: string) {
  const space = label.lastIndexOf(" ");
  return `<span class="beely-arrow-label">${space >= 0 ? label.slice(0, space + 1) : ""}<span class="beely-label-end">${label.slice(space + 1)}${controlIcon("arrow")}</span></span>`;
}
