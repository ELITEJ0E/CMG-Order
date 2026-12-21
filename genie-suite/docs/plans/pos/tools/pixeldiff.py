#!/usr/bin/env python3
"""Measure a golden against its reference by numbers.

  pixeldiff.py G.png R.png [--region x,y,w,h] [--ref-region x,y,w,h] [--max N]
  pixeldiff.py G.png R.png --crop x,y,w,h [--out file.png] [--scale 2]
  pixeldiff.py --all [--out docs/plans/pos/pixel-baseline.tsv] [--only prefix,...]

Ink is a pixel more than 45 away (any channel) from the box's commonest colour.
Differing regions are clusters of 8 px cells holding pixels that differ by more
than 45; per region the ink box of G and of R, the gap in each edge, and the
commonest solid colours are printed. A gap over 2 px or a different commonest
ink is flagged. Run with python3 (not -I: Pillow and numpy live in the user site).
A region with ink on one side only is counted apart (one-sided), not as a gap.
"""
import argparse
import os
import re
import sys
from collections import Counter

import numpy as np
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
PLAN = os.path.dirname(HERE)
REPO = os.path.abspath(os.path.join(PLAN, "..", "..", ".."))
GOLDENS = os.path.join(REPO, "apps", "pos-terminal", "test", "goldens")
REFS = os.path.join(PLAN, "reference", "screens")
BASELINE = os.path.join(PLAN, "pixel-baseline.tsv")

INK = 45
CELL = 8
GAP = 5
PAD = 3
BAR = 2

ALIASES = {
    "shell_side_rail": "j01",
    "shell_side_rail_offline": "j01",
    "banner_offline": "h03",
    "banner_training": "h02",
    "banner_training_offline": "h02",
    "toast": "c07",
    "dialog": "a05",
    "shell_top_bar": "b01",
}


def load(path):
    return np.asarray(Image.open(path).convert("RGB")).astype(np.int16)


def parse_box(text):
    x, y, w, h = (int(v) for v in text.split(","))
    return x, y, w, h


def hexc(c):
    return "#%02X%02X%02X" % tuple(int(v) for v in c)


def commonest(arr):
    flat = arr.reshape(-1, 3)
    keys = flat[:, 0].astype(np.int32) * 65536 + flat[:, 1] * 256 + flat[:, 2]
    vals, counts = np.unique(keys, return_counts=True)
    order = np.argsort(-counts)
    return [
        (np.array([v >> 16, (v >> 8) & 255, v & 255]), int(counts[i]))
        for i in order[:6]
        for v in [int(vals[i])]
    ]


def ink_box(crop):
    bg = commonest(crop)[0][0]
    mask = np.abs(crop - bg).max(axis=2) > INK
    if not mask.any():
        return None, bg, mask
    ys = np.where(mask.any(axis=1))[0]
    xs = np.where(mask.any(axis=0))[0]
    return (int(xs[0]), int(ys[0]), int(xs[-1]) + 1, int(ys[-1]) + 1), bg, mask


def solid_inks(crop, bg, mask, n=3):
    pix = crop[mask]
    if len(pix) == 0:
        return []
    out = [(c, k) for c, k in commonest(pix.reshape(-1, 1, 3)) if k >= 12]
    return out[:n]


def runs(profile, gap):
    idx = np.where(profile)[0]
    if len(idx) == 0:
        return []
    out, start, prev = [], idx[0], idx[0]
    for i in idx[1:]:
        if i - prev > gap:
            out.append((int(start), int(prev) + 1))
            start = i
        prev = i
    out.append((int(start), int(prev) + 1))
    return out


def xy_cut(d, x0, y0, axis, out, tried=0):
    sub = d[y0[0] : y0[1], x0[0] : x0[1]]
    if not sub.any():
        return
    prof = sub.any(axis=1) if axis == 0 else sub.any(axis=0)
    parts = runs(prof, GAP)
    if len(parts) == 1:
        if tried:
            ys = np.where(sub.any(axis=1))[0]
            xs = np.where(sub.any(axis=0))[0]
            out.append((x0[0] + int(xs[0]), y0[0] + int(ys[0]), x0[0] + int(xs[-1]) + 1, y0[0] + int(ys[-1]) + 1))
            return
        xy_cut(d, x0, y0, 1 - axis, out, 1)
        return
    for a, b in parts:
        if axis == 0:
            xy_cut(d, x0, (y0[0] + a, y0[0] + b), 1, out)
        else:
            xy_cut(d, (x0[0] + a, x0[0] + b), y0, 0, out)


def diff_regions(g, r):
    h, w = g.shape[:2]
    d = np.abs(g - r).max(axis=2) > INK
    ch, cw = -(-h // CELL), -(-w // CELL)
    pad = np.zeros((ch * CELL, cw * CELL), bool)
    pad[:h, :w] = d
    n_cells = int(pad.reshape(ch, CELL, cw, CELL).any(axis=(1, 3)).sum())
    boxes = []
    xy_cut(d, (0, w), (0, h), 0, boxes)
    regions = []
    for x0, y0, x1, y1 in boxes:
        sub = np.zeros((-(-(y1 - y0) // CELL) * CELL, -(-(x1 - x0) // CELL) * CELL), bool)
        sub[: y1 - y0, : x1 - x0] = d[y0:y1, x0:x1]
        count = int(sub.reshape(sub.shape[0] // CELL, CELL, sub.shape[1] // CELL, CELL).any(axis=(1, 3)).sum())
        regions.append((x0, y0, x1, y1, count))
    regions.sort(key=lambda t: -t[4])
    return regions, n_cells


def measure_region(g, r, reg):
    x0, y0, x1, y1, cells = reg
    h, w = g.shape[:2]
    x0, y0, x1, y1 = max(0, x0 - PAD), max(0, y0 - PAD), min(w, x1 + PAD), min(h, y1 + PAD)
    out = {"cells": cells, "box": (x0, y0, x1, y1)}
    boxes = []
    for img in (g, r):
        crop = img[y0:y1, x0:x1]
        b, bg, mask = ink_box(crop)
        boxes.append((b, bg, solid_inks(crop, bg, mask)))
    out["g"], out["r"] = boxes
    gb, rb = boxes[0][0], boxes[1][0]
    if gb and rb:
        gaps = (gb[0] - rb[0], gb[1] - rb[1], gb[2] - rb[2], gb[3] - rb[3])
        out["gaps"] = gaps
        out["worst"] = max(abs(v) for v in gaps)
    else:
        out["gaps"] = None
        out["worst"] = 999
    gi = boxes[0][2][0][0] if boxes[0][2] else None
    ri = boxes[1][2][0][0] if boxes[1][2] else None
    out["ink_ok"] = gi is not None and ri is not None and tuple(gi) == tuple(ri)
    return out


def compare(gpath, rpath, region=None, ref_region=None):
    g, r = load(gpath), load(rpath)
    if region:
        x, y, w, h = region
        g = g[y : y + h, x : x + w]
        rx, ry, rw, rh = ref_region or region
        r = r[ry : ry + rh, rx : rx + rw]
    if g.shape != r.shape:
        return {"size": (g.shape[1], g.shape[0], r.shape[1], r.shape[0])}
    regions, n_cells = diff_regions(g, r)
    return {
        "cells": n_cells,
        "regions": [measure_region(g, r, reg) for reg in regions],
        "origin": region[:2] if region else (0, 0),
    }


def summary(res):
    if "size" in res:
        return {"worst": 999, "over": 999, "cells": 999, "inks": 0, "missing": 0}
    regs = res["regions"]
    both = [m for m in regs if m["gaps"]]
    return {
        "worst": max([m["worst"] for m in both] or [0]),
        "over": sum(1 for m in both if m["worst"] > BAR),
        "missing": len(regs) - len(both),
        "cells": res["cells"],
        "inks": sum(1 for m in regs if not m["ink_ok"]),
    }


def fmt_box(b, ox, oy, x0, y0):
    if not b:
        return "none"
    return "x %d-%d y %d-%d (%dx%d)" % (
        b[0] + x0 + ox, b[2] + x0 + ox, b[1] + y0 + oy, b[3] + y0 + oy, b[2] - b[0], b[3] - b[1]
    )


def report(res, limit):
    if "size" in res:
        print("SIZE differs: golden %dx%d, reference %dx%d" % res["size"])
        return
    s = summary(res)
    print(
        "differing cells %d, regions %d, worst gap %d px, regions over %d px: %d, one-sided regions: %d, ink mismatches: %d"
        % (res["cells"], len(res["regions"]), s["worst"], BAR, s["over"], s["missing"], s["inks"])
    )
    ox, oy = res["origin"]
    for i, m in enumerate(res["regions"][:limit]):
        x0, y0, x1, y1 = m["box"]
        flag = []
        if m["worst"] > BAR:
            flag.append("GAP>2")
        if not m["ink_ok"]:
            flag.append("INK")
        print("#%d cells %d around x %d-%d y %d-%d %s" % (i + 1, m["cells"], x0 + ox, x1 + ox, y0 + oy, y1 + oy, " ".join(flag)))
        for tag in ("g", "r"):
            b, bg, inks = m[tag]
            print(
                "   %s %s bg %s ink %s"
                % (tag.upper(), fmt_box(b, ox, oy, x0, y0), hexc(bg), " ".join("%s:%d" % (hexc(c), k) for c, k in inks) or "none")
            )
        if m["gaps"]:
            gx0, gy0, gx1, gy1 = m["gaps"]
            print("   gap left %+d top %+d right %+d bottom %+d  width %+d height %+d" % (gx0, gy0, gx1, gy1, gx1 - gx0, gy1 - gy0))
    if len(res["regions"]) > limit:
        print("... %d more regions (--max)" % (len(res["regions"]) - limit))


def prefix_of(name):
    m = re.match(r"^([a-z]\d{2})_", name)
    return m.group(1) if m else None


def reference_for(stem):
    key = ALIASES.get(stem) or prefix_of(stem)
    if not key:
        return None
    for f in sorted(os.listdir(REFS)):
        if f.startswith(key + "-"):
            return os.path.join(REFS, f)
    return None


def run_all(out, only, directory=None):
    directory = directory or GOLDENS
    rows = []
    for f in sorted(os.listdir(directory)):
        if not f.endswith(".png"):
            continue
        stem = f[:-4]
        if only and not any(stem.startswith(p) for p in only):
            continue
        ref = reference_for(stem)
        if not ref:
            continue
        res = compare(os.path.join(directory, f), ref)
        s = summary(res)
        rows.append((stem, os.path.basename(ref), s["worst"], s["over"], s["cells"], s["inks"], s["missing"]))
        print("%-34s %-46s worst %3d over %3d cells %4d ink %3d one-sided %3d" % rows[-1])
    with open(out, "w") as fh:
        fh.write("golden\treference\tworst_gap\tregions_over_2px\tdiffering_cells\tink_mismatches\tone_sided_regions\n")
        for row in rows:
            fh.write("\t".join(str(v) for v in row) + "\n")
    print("wrote %s (%d goldens)" % (out, len(rows)))


def crop_pair(gpath, rpath, box, out, scale):
    x, y, w, h = box
    a = Image.open(gpath).convert("RGB").crop((x, y, x + w, y + h))
    b = Image.open(rpath).convert("RGB").crop((x, y, x + w, y + h))
    if scale != 1:
        a = a.resize((w * scale, h * scale), Image.NEAREST)
        b = b.resize((w * scale, h * scale), Image.NEAREST)
    sheet = Image.new("RGB", (a.width * 2 + 8, a.height), (255, 0, 255))
    sheet.paste(a, (0, 0))
    sheet.paste(b, (a.width + 8, 0))
    sheet.save(out)
    print("wrote %s: golden left, reference right" % out)


def main():
    p = argparse.ArgumentParser()
    p.add_argument("golden", nargs="?")
    p.add_argument("reference", nargs="?")
    p.add_argument("--region")
    p.add_argument("--ref-region")
    p.add_argument("--max", type=int, default=25)
    p.add_argument("--crop")
    p.add_argument("--out")
    p.add_argument("--scale", type=int, default=2)
    p.add_argument("--all", action="store_true")
    p.add_argument("--only", default="")
    p.add_argument("--dir")
    a = p.parse_args()
    if a.all:
        run_all(a.out or BASELINE, [s for s in a.only.split(",") if s], a.dir)
        return
    if not (a.golden and a.reference):
        p.error("golden and reference are needed")
    if a.crop:
        crop_pair(a.golden, a.reference, parse_box(a.crop), a.out or "/tmp/pixeldiff-crop.png", a.scale)
        return
    res = compare(
        a.golden,
        a.reference,
        parse_box(a.region) if a.region else None,
        parse_box(a.ref_region) if a.ref_region else None,
    )
    report(res, a.max)


if __name__ == "__main__":
    sys.exit(main())
