const counts = new Map(
  Object.entries({
    a: 1,
    an: 1,
    one: 1,
    two: 2,
    three: 3,
    four: 4,
    five: 5,
    six: 6,
    seven: 7,
    eight: 8,
    nine: 9,
    ten: 10,
    eleven: 11,
    twelve: 12,
  }),
);
const normalize = (text) =>
  String(text ?? "")
    .normalize("NFKC")
    .toLowerCase()
    .replace(/&/g, " and ")
    .replace(/[^\p{L}\p{N}\s]+/gu, " ")
    .replace(/\s+/g, " ")
    .trim();
const words = (s) => normalize(s).split(" ").filter(Boolean);
const singular = (s) =>
  s === "fries"
    ? "fries"
    : s.length > 3 && s.endsWith("s") && !s.endsWith("ss")
      ? s.slice(0, -1)
      : s;
const aliases = {
  f03: ["chicken burger", "crispy burger"],
  f01: ["chicken plate", "grilled chicken plate"],
  f04: ["corn ribs"],
  f05: ["lemon tea"],
  n26: ["prawn wantan noodles", "prawn wantan hor fun", "prawn wantan ho fun", "prawn wan tan hor fun", "prawn wonton hor fun", "prawn wantan mee", "prawn wan tan mee"],
  n02: ["curry mee", "curry noodles"],
  r01: ["nasi lemak"],
  g01: ["avocado bowl"],
  g02: ["tofu bowl"],
  g03: ["garden wrap"],
  g05: ["oat latte"],
};
const choiceAliases = {
  cheese: ["cheese"],
  avo: ["avo"],
  iced: ["ice", "cold"],
  chips: ["chips"],
  slaw: ["slaw"],
  corn: ["corn"],
};
const ignored = new Set(
  words(
    "i would like id i want could can may please have get order add for me give us the a an and with also some extra tambah piece pieces pc pcs x number no of each",
  ),
);
function match(haystack, needle, at) {
  if (!needle.length) return false;
  return needle.every(
    (term, i) =>
      haystack[at + i] && singular(haystack[at + i]) === singular(term),
  );
}
function quantity(prefix) {
  const check = prefix.filter(
    (w) => !["x", "piece", "pieces", "pc", "pcs", "of"].includes(w),
  );
  for (let i = check.length - 1; i >= 0; i--) {
    const token = check[i],
      n = counts.get(token) ?? (/^\d+$/.test(token) ? Number(token) : null);
    if (n !== null) return { qty: n, used: new Set([token]) };
  }
  return { qty: 1, used: new Set() };
}
export function voiceSuggestions(text, products) {
  const raw = String(text ?? "").slice(0, 360);
  const tokens = words(raw.replace(/[;,]/g, " then "));
  const catalog = products.filter((p) => p.available !== false);
  const names = catalog
    .flatMap((p) =>
      [p.name, p.local, p.code, ...(aliases[p.id] || [])].map((label) => ({
        p,
        t: words(label),
      })),
    )
    .sort((a, b) => b.t.length - a.t.length);
  const matches = [];
  for (let i = 0; i < tokens.length; i++) {
    const found = names.filter((x) => match(tokens, x.t, i));
    if (!found.length) continue;
    const largest = found[0].t.length;
    const candidates = [
      ...new Map(
        found.filter((x) => x.t.length === largest).map((x) => [x.p.id, x]),
      ).values(),
    ];
    matches.push({ start: i, end: i + largest, candidates });
    i += largest - 1;
  }
  const boundary = (tokens, from, to) => {
    let last = -1;
    for (let k = from; k < to; k++)
      if (["and", "then", "plus", "also"].includes(tokens[k])) last = k;
    return last;
  };
  const suggestions = [],
    warnings = [];
  for (let i = 0; i < matches.length; i++) {
    const hit = matches[i],
      prev = matches[i - 1],
      next = matches[i + 1];
    const left = prev ? boundary(tokens, prev.end, hit.start) : -1;
    const right = next ? boundary(tokens, hit.end, next.start) : -1;
    const prefix = tokens.slice(
      prev ? (left >= 0 ? left + 1 : prev.end) : 0,
      hit.start,
    );
    const tail = tokens.slice(
      hit.end,
      next ? (right >= 0 ? right : hit.end) : tokens.length,
    );
    if (hit.candidates.length !== 1) {
      warnings.push(
        "More than one dish matches: " +
          hit.candidates.map((x) => x.p.name).join(", "),
      );
      continue;
    }
    const p = hit.candidates[0].p,
      { qty, used } = quantity(prefix),
      options = {},
      residue = [];
    const cleanPrefix = prefix.filter(
      (w) => !ignored.has(w) && !used.has(w) && w !== "then",
    );
    if (cleanPrefix.length) residue.push(...cleanPrefix);
    const choices = (p.options || [])
      .flatMap((group) =>
        group.choices.flatMap((choice) =>
          [choice.name, ...(choiceAliases[choice.id] || [])].map((label) => ({
            group,
            choice,
            t: words(label),
          })),
        ),
      )
      .sort((a, b) => b.t.length - a.t.length);
    for (let j = 0; j < tail.length; j++) {
      const w = tail[j];
      if (
        [
          "no",
          "without",
          "hold",
          "skip",
          "remove",
          "not",
          "minus",
          "omit",
          "except",
        ].includes(w)
      ) {
        residue.push(...tail.slice(j));
        break;
      }
      if (
        w === "then" ||
        (w === "and" && /^(a|an|\d+)$/.test(tail[j + 1] || ""))
      ) {
        residue.push(...tail.slice(j + 1));
        break;
      }
      const found = choices.filter((x) => match(tail, x.t, j));
      if (found.length) {
        const best = found[0],
          peers = new Set(
            found
              .filter((x) => x.t.length === best.t.length)
              .map((x) => x.group.id + ":" + x.choice.id),
          );
        if (
          peers.size > 1 ||
          (options[best.group.id]?.length >= (best.group.max ?? 99) &&
            !options[best.group.id].includes(best.choice.id))
        )
          residue.push(best.choice.name);
        else
          options[best.group.id] = [
            ...new Set([...(options[best.group.id] || []), best.choice.id]),
          ];
        j += best.t.length - 1;
        continue;
      }
      if (!ignored.has(w)) residue.push(w);
    }
    const missing = (p.options || [])
      .filter(
        (g) => (options[g.id]?.length || 0) < (g.min || (g.required ? 1 : 0)),
      )
      .map((g) => g.title);
    if (residue.length)
      warnings.push(
        "Review unclear words for " +
          p.name +
          ": “" +
          residue.join(" ") +
          "”. Nothing was applied for those words.",
      );
    if (!Number.isInteger(qty) || qty < 1 || qty > 20) {
      warnings.push("Choose a quantity from 1 to 20 for " + p.name + ".");
      continue;
    }
    suggestions.push({
      id: p.id,
      name: p.name,
      qty,
      options,
      missing,
      needsReview: !!residue.length,
    });
  }
  if (!suggestions.length && !warnings.length)
    warnings.push(
      "No dish matched this menu. Try a dish name or its menu code.",
    );
  return { suggestions, warnings };
}
