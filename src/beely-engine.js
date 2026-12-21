/* Beely Appearance colour engine. One copy, shared by the proposal page and the flow page.
   WCAG 2 contrast, OKLCH shades. Exposes window.BeelyEngine. */
(function () {
  // Templates: colours plus a style (amount 0 to 4, corners 0 to 2, finish and level 0 to 2, glass).
  var PRESETS = {
    Beely: {
      p: "#0600EC",
      s: "#FFDF68",
      tone: "Warm",
      style: {
        amount: 2,
        corners: 1,
        finish: "none",
        finishLevel: 1,
        glass: false,
      },
    },
    Rose: {
      p: "#A61E36",
      s: "#F6D2C8",
      tone: "White",
      style: {
        amount: 3,
        corners: 2,
        finish: "none",
        finishLevel: 1,
        glass: false,
      },
    },
    Clover: {
      p: "#1E6B45",
      s: "#F2E3A6",
      tone: "Warm",
      style: {
        amount: 2,
        corners: 1,
        finish: "paper",
        finishLevel: 0,
        glass: false,
      },
    },
    Meadow: {
      p: "#56662C",
      s: "#EAD9AE",
      tone: "Warm",
      style: {
        amount: 1,
        corners: 0,
        finish: "paper",
        finishLevel: 1,
        glass: false,
      },
    },
    Hibiscus: {
      p: "#C8102E",
      s: "#FFD76A",
      tone: "Warm",
      style: {
        amount: 3,
        corners: 2,
        finish: "none",
        finishLevel: 1,
        glass: true,
        glassOpacity: 0.3,
      },
    },
    Orchid: {
      p: "#5A3C8C",
      s: "#F3DDA8",
      tone: "Cool",
      style: {
        amount: 2,
        corners: 2,
        finish: "dots",
        finishLevel: 0,
        glass: false,
      },
    },
    Daisy: {
      p: "#8F4A0E",
      s: "#FBD872",
      tone: "White",
      style: {
        amount: 3,
        corners: 2,
        finish: "dots",
        finishLevel: 1,
        glass: false,
      },
    },
    Linen: {
      p: "#2E2A26",
      s: "#E6D7BD",
      tone: "Warm",
      style: {
        amount: 0,
        corners: 0,
        finish: "grain",
        finishLevel: 1,
        glass: true,
        glassOpacity: 0.7,
      },
    },
  };
  var LOGO = ["#2F6B3A", "#8C5A2B", "#3A2E28"];
  // Main colour seeds; Soft is calculated from them (softOf).
  var BOLD = [
    "#A61E36",
    "#C2410C",
    "#1E6B45",
    "#0F766E",
    "#0600EC",
    "#5A3C8C",
    "#A3305C",
    "#2E2A26",
  ];
  // Five backgrounds on one temperature scale, cool to warm. Mist and Sand are the deeper cool and warm
  // (OKLCH lightness -0.035, a little more chroma). Each has a light and a dark version.
  var TONE_ORDER = ["Mist", "Cool", "White", "Warm", "Sand"];
  var TONES = {
    Mist: "#E6EAEF",
    Cool: "#F3F5F8",
    White: "#FFFFFF",
    Warm: "#F6F3EB",
    Sand: "#EDE7D9",
  };
  // Each tone carries its own neutrals: surface (toggle track), divider line, photo placeholder.
  var SURF = {
    White: ["#E6E6E6", "#EBEBEB", "#F0F0F0"],
    Warm: ["#E2DED5", "#E2DED5", "#ECE8DF"],
    Sand: ["#DAD2C2", "#DAD2C2", "#E3DCCC"],
    Cool: ["#DDE2EA", "#E1E5EC", "#E6EAF0"],
    Mist: ["#CED7E5", "#D3DAE6", "#D8DFE9"],
  };
  var WHITE = "#FFFFFF",
    BLACK = "#000000",
    MUTED = "#5F5F5F";

  function rgb(h) {
    h = h.replace("#", "");
    return [0, 2, 4].map(function (i) {
      return parseInt(h.substr(i, 2), 16) / 255;
    });
  }
  function lin(c) {
    return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
  }
  function unlin(c) {
    return c <= 0.0031308 ? 12.92 * c : 1.055 * Math.pow(c, 1 / 2.4) - 0.055;
  }
  function lum(h) {
    var c = rgb(h).map(lin);
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function cr(a, b) {
    var x = lum(a),
      y = lum(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  }
  function hex(c) {
    return (
      "#" +
      c
        .map(function (v) {
          var n = Math.round(Math.min(1, Math.max(0, v)) * 255);
          return (n < 16 ? "0" : "") + n.toString(16);
        })
        .join("")
        .toUpperCase()
    );
  }
  function oklch(h) {
    var c = rgb(h).map(lin);
    var l = Math.cbrt(
      0.4122214708 * c[0] + 0.5363325363 * c[1] + 0.0514459929 * c[2],
    );
    var m = Math.cbrt(
      0.2119034982 * c[0] + 0.6806995451 * c[1] + 0.1073969566 * c[2],
    );
    var s = Math.cbrt(
      0.0883024619 * c[0] + 0.2817188376 * c[1] + 0.6299787005 * c[2],
    );
    var L = 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s;
    var A = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
    var B = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;
    return [
      L,
      Math.sqrt(A * A + B * B),
      ((Math.atan2(B, A) * 180) / Math.PI + 360) % 360,
    ];
  }
  function toLinear(L, C, H) {
    var a = C * Math.cos((H * Math.PI) / 180),
      b = C * Math.sin((H * Math.PI) / 180);
    var l = Math.pow(L + 0.3963377774 * a + 0.2158037573 * b, 3);
    var m = Math.pow(L - 0.1055613458 * a - 0.0638541728 * b, 3);
    var s = Math.pow(L - 0.0894841775 * a - 1.291485548 * b, 3);
    return [
      4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
      -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
      -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ];
  }
  function inGamut(c) {
    return c.every(function (v) {
      return v >= -1e-4 && v <= 1 + 1e-4;
    });
  }
  function fromOklch(L, C, H) {
    if (!inGamut(toLinear(L, C, H))) {
      var lo = 0,
        hi = C;
      for (var i = 0; i < 24; i++) {
        var mid = (lo + hi) / 2;
        if (inGamut(toLinear(L, mid, H))) lo = mid;
        else hi = mid;
      }
      C = lo;
    }
    return hex(toLinear(L, C, H).map(unlin));
  }
  function deepen(h, against, target) {
    var o = oklch(h);
    for (var L = o[0]; L > 0.05; L -= 0.01) {
      var c = fromOklch(L, o[1], o[2]);
      if (cr(c, against) >= target) return c;
    }
    return BLACK;
  }
  function textOn(bg) {
    return cr(bg, WHITE) >= 4.5
      ? WHITE
      : cr(bg, BLACK) >= 4.5
        ? BLACK
        : cr(bg, WHITE) > cr(bg, BLACK)
          ? WHITE
          : BLACK;
  }
  function hueGap(a, b) {
    var d = Math.abs(a - b) % 360;
    return d > 180 ? 360 - d : d;
  }

  // Points colour suggestions, calculated from the main colour (no fixed list):
  // two warm, food friendly tints whose hue is pulled into the warm band (25 to 100 degrees).
  function warmBand(h) {
    h = (h + 360) % 360;
    if (h >= 25 && h <= 100) return h;
    return hueGap(h, 25) < hueGap(h, 100) ? 25 : 100;
  }
  function suggest(main) {
    var o = oklch(main),
      c = Math.max(0.04, Math.min(0.11, 0.3 * o[1] + 0.035));
    var hues =
      o[1] < 0.03 ? [90, 55] : [warmBand(o[2] + 180), warmBand(o[2] + 40)];
    return [fromOklch(0.92, c, hues[0]), fromOklch(0.9, c, hues[1])];
  }
  // Colour wheel options from the main colour's hue, light enough for black text.
  function wheel(main) {
    var h = oklch(main)[2];
    return [
      [35, "Close to your colour"],
      [150, "Fresh contrast"],
      [180, "Opposite your colour"],
      [-35, "Close to your colour"],
      [-150, "Fresh contrast"],
    ].map(function (x) {
      return { hex: fromOklch(0.91, 0.09, (h + x[0] + 360) % 360), why: x[1] };
    });
  }

  // Storefront colour rules: two helpers and six tokens. The Dine in | Takeaway toggle is neutral, not themed. Inputs are main, points and the background tone.
  //   ink(fill): black or white text, whichever reads on the fill (4.5 : 1).
  //   shade(colour, on, ratio): the same hue, darker, until it reaches the ratio on `on`; unchanged if it already does.
  // Background: one of the 5 names, or a typed code. A typed code gets its neutrals worked out the same way the
  // named ones were: same hue, low chroma, lightness lowered by 0.063 (track), 0.055 (dividers), 0.033 (photo placeholder).
  // Dark version: the same hue at OKLCH lightness 0.23 (0.18 for the deeper Sand and Mist), chroma capped at 0.02.
  function darkOf(tone) {
    var o = oklch(TONES[tone] || TONES.Warm);
    return fromOklch(
      tone === "Sand" || tone === "Mist" ? 0.18 : 0.23,
      Math.min(o[1] * 2, 0.02),
      o[2] || 80,
    );
  }
  // Effective scheme: Auto follows the customer's phone (st.device), otherwise the owner's choice.
  function schemeOf(st) {
    var m = st.scheme || "light";
    return m === "auto" ? (st.device === "dark" ? "dark" : "light") : m;
  }
  function mix(a, b, t) {
    var x = rgb(a),
      y = rgb(b);
    return hex(
      [0, 1, 2].map(function (i) {
        return x[i] + (y[i] - x[i]) * t;
      }),
    );
  }
  // Background on two controls. Temperature runs cool (hue 250) through no colour to warm (hue 75).
  // Tint runs light to deep: light pages L 1.0 to 0.90, dark pages L 0.16 to 0.26. Black text stays 7 : 1 across the whole grid.
  var LOOKBG = {
    Mist: [0.08, 0.65],
    Cool: [0.25, 0.25],
    White: [0.5, 0],
    Warm: [0.78, 0.3],
    Sand: [0.9, 0.65],
  };
  function bgFrom(temp, tint, scheme) {
    var k = Math.abs(2 * temp - 1),
      t = Math.max(0, Math.min(1, tint)),
      // Hue moves with temperature too: Mist leans cyan (220), Cool is blue (250), Warm is orange (75), Sand deeper amber (62).
      hue =
        temp < 0.5
          ? 220 + 30 * Math.max(0, Math.min(1, (temp - 0.08) / 0.17))
          : 75 - 13 * Math.max(0, Math.min(1, (temp - 0.78) / 0.12));
    return scheme === "dark"
      ? fromOklch(0.16 + 0.1 * t, (0.006 + 0.014 * t) * k, hue)
      : fromOklch(0.975 - 0.075 * t, (0.02 + 0.02 * t) * Math.pow(k, 0.9), hue);
  }
  function bgOfSt(st, scheme) {
    return st.temp != null
      ? bgFrom(st.temp, st.tint == null ? 0.25 : st.tint, scheme)
      : bgOf(st.tone, scheme);
  }
  function bgOf(tone, scheme) {
    return scheme === "dark" ? darkOf(tone) : TONES[tone] || TONES.Warm;
  }
  function neutralsFrom(bg) {
    var o = oklch(bg),
      c = Math.min(o[1], 0.04),
      k = isDark(bg) ? 1.4 : -1; // dark pages step lighter
    return [
      fromOklch(o[0] + k * 0.063, c, o[2]),
      fromOklch(o[0] + k * 0.055, c, o[2]),
      fromOklch(o[0] + k * 0.033, c, o[2]),
    ];
  }
  function neutralsOf(tone, scheme) {
    if (scheme !== "dark" && SURF[tone]) return SURF[tone];
    return neutralsFrom(bgOf(tone, scheme));
  }
  // Dark page (white text reads better than black): page text, captions and cards invert. Preview only for now.
  function isDark(bg) {
    return cr(WHITE, bg) > cr(BLACK, bg);
  }
  function lighten(h, against, target) {
    var o = oklch(h);
    for (var L = o[0]; L < 0.99; L += 0.01) {
      var c = fromOklch(L, o[1], o[2]);
      if (cr(c, against) >= target) return c;
    }
    return WHITE;
  }
  // Finish: a tone on tone texture over the page and header only. The owner sets Opacity from 0 up to the strongest
  // the page allows (black text 7 : 1 and grey captions 4.5 : 1 on the worst texture), so no setting can break reading.
  var SAFE = {};
  function texColor(bg) {
    var o = oklch(bg);
    return fromOklch(
      isDark(bg) ? Math.min(o[0] + 0.18, 0.95) : Math.max(o[0] - 0.18, 0.05),
      Math.min(o[1] * 3 + 0.01, 0.06),
      o[2],
    );
  }
  function safeStrength(bg) {
    var key = bg;
    if (SAFE[key] != null) return SAFE[key];
    var dark = isDark(bg),
      tc = texColor(bg),
      best = 0,
      base = oklch(bg);
    for (var o = 0; o <= 1.0001; o += 0.02) {
      var b2 = mix(bg, tc, o),
        ok;
      if (dark)
        ok =
          cr(WHITE, b2) >= 7 &&
          cr(
            lighten(
              fromOklch(base[0], Math.min(base[1], 0.02), base[2]),
              b2,
              4.5,
            ),
            b2,
          ) >= 4.5;
      else ok = cr(BLACK, b2) >= 7 && cr(deepen(MUTED, b2, 4.5), b2) >= 4.5;
      if (ok) best = o;
      else break;
    }
    return (SAFE[key] = Math.min(0.85, best)); // the strongest the page allows; the owner's Opacity slider scales it
  }
  function lumOf(h) {
    return lum(h);
  }
  function lumHex(L) {
    var v = unlin(Math.max(0, Math.min(1, L)));
    return hex([v, v, v]);
  } // grey of a given luminance
  function derive(st) {
    var scheme = schemeOf(st),
      main = st.main,
      om = oklch(main),
      dark = false;
    var bg0 = bgOfSt(st, scheme);
    dark = isDark(bg0);
    var am = st.amount == null ? 2 : st.amount; // 0 Quiet, 1 Soft, 2 Balanced, 3 Rich, 4 Bold
    // Amount, Rich and Bold: the page takes a wash of the brand. It keeps the chosen background's lightness and warmth:
    // the hue turns part of the way to the brand and the colour rises, so Warm and Cool stay different at every step.
    var wa = [0, 0, 0, 0.3, 0.55][am];
    if (wa) {
      // Add the brand's direction to the page's own colour (not a hue turn, which would pass through green for a blue brand on warm).
      var ow = oklch(bg0),
        r = Math.PI / 180,
        add = wa * Math.min(om[1] * 0.45, 0.06) * 0.7;
      var ax = ow[1] * Math.cos(ow[2] * r) + add * Math.cos(om[2] * r),
        ay = ow[1] * Math.sin(ow[2] * r) + add * Math.sin(om[2] * r);
      bg0 = fromOklch(
        ow[0] + (dark ? 1 : -1) * wa * 0.035,
        Math.hypot(ax, ay),
        (Math.atan2(ay, ax) / r + 360) % 360,
      );
    }
    // Finish: Light, Medium or Strong sets how far the darkest speck sits from the page: 1.06, 1.12 or 1.20 : 1.
    var fin =
      st.finish && st.finish !== "matte" && st.finish !== "none"
        ? st.finish
        : "";
    var texC = texColor(bg0),
      texMax = 0,
      texO = 0;
    if (fin) {
      var tgt = [1.06, 1.12, 1.2][
          Math.max(0, Math.min(2, st.finishLevel == null ? 1 : st.finishLevel))
        ],
        lo = 0,
        hi = 1;
      for (var q = 0; q < 20; q++) {
        var md = (lo + hi) / 2;
        if (cr(mix(bg0, texC, md), bg0) < tgt) lo = md;
        else hi = md;
      }
      texO = hi;
      texMax = safeStrength(bg0);
    }
    var bg = texO ? mix(bg0, texC, texO) : bg0; // page colour as the captions see it, pattern included
    // Points colour is optional. Without it the tile is a pale tint of the main colour.
    var one = st.points == null || st.points === "";
    var pts = one
        ? fromOklch(0.93, Math.min(om[1] * 0.35, 0.05), om[2])
        : st.points,
      pcol = one ? main : pts;
    var onMain = textOn(main),
      onPoints = textOn(pts),
      ob = oklch(bg);
    var card = dark
      ? fromOklch(ob[0] + 0.06, Math.min(ob[1], 0.04), ob[2])
      : WHITE;
    var t = {
      action: main, // 1. buttons, + and the cart bar: the colour as chosen
      onAction: onMain, // 2. text and icons on them
      link: dark ? lighten(main, bg, 4.5) : deepen(main, bg, 4.5), // 3. link text on the page
      savingsIcon: dark ? lighten(pcol, card, 3) : deepen(pcol, WHITE, 4.5), // 4. rewards card border
      onPoints: onPoints, // 5. text on the points colour (earned banner)
      coinIcon: onPoints === WHITE ? WHITE : deepen(pcol, pts, 3), // 6. coin icon: white on a dark tile, else a deeper shade
    };
    // Glass: a frosted layer for the fixed bar, sheet and corner buttons. Clear is the lowest opacity at which ink still
    // reads on the worst blurred photo (dark, bright or mid); Frosted is 92%. The owner's slider moves between them.
    var gink = dark ? WHITE : BLACK,
      gm = 0.92;
    for (var ga = 0.05; ga <= 0.92; ga += 0.01) {
      if (
        [0.04, 0.2, 0.5, 0.9].every(function (lp) {
          return cr(gink, lumHex(ga * lumOf(card) + (1 - ga) * lp)) >= 4.5;
        })
      ) {
        gm = ga;
        break;
      }
    }
    var gop = st.glassOpacity == null ? 0.5 : st.glassOpacity,
      galpha = gm + (0.92 - gm) * Math.max(0, Math.min(1, gop));
    t.glassMin = gm;
    t.glassA = galpha;
    t.glassColor = mix(card, main, 0.08);
    t.headBg = card;
    t.points = pts;
    t.one = one;
    t.amount = am;
    t.scheme = scheme;
    t.texO = texO;
    t.texMax = texMax;
    t.texC = texC;
    t.fin = fin;
    t.bgBase = bg0;
    t.bg = bg;
    t.dark = dark;
    t.card = card;
    t.ink = dark ? WHITE : BLACK;
    t.muted = dark
      ? lighten(fromOklch(ob[0], Math.min(ob[1], 0.02), ob[2]), bg, 4.5)
      : deepen(MUTED, bg, 4.5);
    // Amount, Subtle: the + is a pale tint of the main colour with a main colour icon. No stroke.
    // A filled button must also stand out from what it sits on (the page and the card), not only carry readable text.
    // Solid fills (Balanced, Rich) need 3 : 1 against both, the WCAG rule for the shape of a control; the colour keeps its hue and moves
    // lighter on dark pages or deeper on light ones until it gets there (a near black brand on a dark page becomes a light button).
    // Tonal fills (Soft) are meant to be quiet, so they need a visible 1.4 : 1 step and their label carries 7 : 1 instead of 4.5.
    var sep = function (h, target) {
      var o = oklch(h),
        ok = function (c) {
          return Math.min(cr(c, bg), cr(c, card)) >= target;
        };
      if (ok(h)) return h;
      for (var L = o[0], i = 0; i < 100; i++) {
        L += dark ? 0.01 : -0.01;
        if (L <= 0.02 || L >= 0.98) break;
        var c = fromOklch(L, o[1], o[2]);
        if (ok(c)) return c;
      }
      return dark
        ? fromOklch(0.92, Math.min(o[1], 0.04), o[2])
        : fromOklch(0.25, o[1], o[2]);
    };
    var pf = sep(
      dark
        ? fromOklch(0.32, Math.min(om[1] * 0.5, 0.07), om[2])
        : fromOklch(0.92, Math.min(om[1] * 0.4, 0.06), om[2]),
      1.4,
    );
    var solid = sep(main, 3),
      onSolid = textOn(solid);
    t.plusBg = am === 0 ? card : am === 1 ? pf : solid;
    t.plusInk =
      am === 0
        ? t.ink
        : am === 1
          ? dark
            ? lighten(main, pf, 7)
            : deepen(main, pf, 7)
          : onSolid;
    if (am >= 2) {
      t.action = solid;
      t.onAction = onSolid;
    }
    t.rich = am >= 3;
    t.wash = wa;
    // Amount, Quiet: the Checkout and Pay bars are ink, not brand. Soft: they are tonal, a pale brand tint with a brand ink label.
    if (am === 0) {
      t.action = t.ink;
      t.onAction = dark ? BLACK : WHITE;
    }
    if (am === 1) {
      t.action = pf;
      t.onAction = t.plusInk;
    }
    t.onMain = onMain;
    t.light = onMain === BLACK || cr(main, bg) < 3;
    // Dine in | Takeaway switch: neutral, never brand. The selected side must look raised and clearly different from the track
    // (light pages: white pill with a shadow; dark pages a lighter grey pill, since a shadow does not show on dark), and the unselected label still reads at 4.5 : 1.
    var nn =
        wa || st.temp != null
          ? neutralsFrom(bg0)
          : neutralsOf(st.tone || "Warm", scheme),
      track = nn[0],
      ot = oklch(track);
    // Light pages: the white pill needs a track at least 1.3 : 1 darker, or it disappears on a white page.
    if (!dark) {
      for (var tk = ot[0]; tk > 0.6 && cr(WHITE, track) < 1.3; tk -= 0.005)
        track = fromOklch(tk, ot[1], ot[2]);
      ot = oklch(track);
    }
    var togOn = WHITE;
    if (dark) {
      togOn = track;
      for (var tl = ot[0]; tl < 0.95; tl += 0.01) {
        togOn = fromOklch(tl, Math.min(ot[1], 0.03), ot[2]);
        if (cr(togOn, track) >= 1.6) break;
      }
    }
    // Meaning colours (success, switch off, empty field, inactive button) are fixed pairs, not brand: one value for light, one for dark.
    t.sem = dark
      ? {
          okText: "#4ADE80",
          okFill: "#22A355",
          swOff: "#4A4744",
          swOffLine: "#6B6763",
          field: "#34312D",
          fieldLine: "#6B6763",
          btnOff: "#3A3863",
          btnOffInk: "#D6D4FF",
        }
      : {
          okText: "#13733A",
          okFill: "#15803D",
          swOff: "#D9D9D6",
          swOffLine: "#898989",
          field: "#EDEAE3",
          fieldLine: "#898989",
          btnOff: "#C9C8F0",
          btnOffInk: "#1F1D52",
        };
    // Two of them are anchored rather than fixed: the success text darkens on deeper light pages until it reads (4.5 : 1 on page and card),
    // and on dark pages the outline of the switch and the code boxes lightens until it shows (3 : 1 on the card).
    var worst = dark
      ? null
      : cr(t.sem.okText, bg) < cr(t.sem.okText, card)
        ? bg
        : card;
    if (!dark && cr(t.sem.okText, worst) < 4.5)
      t.sem.okText = deepen(t.sem.okText, worst, 4.5);
    if (dark) {
      t.sem.swOffLine = lighten(t.sem.swOffLine, card, 3);
      t.sem.fieldLine = t.sem.swOffLine;
    }
    t.togTrack = track;
    t.togOn = togOn;
    t.togOnInk = textOn(togOn);
    t.togOff = dark
      ? lighten(fromOklch(ot[0], Math.min(ot[1], 0.02), ot[2]), track, 4.5)
      : deepen(MUTED, track, 4.5);
    t.checks = {
      page: cr(t.muted, bg),
      mainText: cr(t.onAction, t.action),
      link: cr(t.link, bg),
      border: cr(t.savingsIcon, card),
      pointsText: cr(onPoints, pts),
      coin: cr(t.coinIcon, pts),
      plus: Math.min(cr(t.plusInk, t.plusBg) * 1.5, 99),
      ink: cr(t.ink, bg),
      glass: cr(
        t.ink,
        lumHex(galpha * lumOf(card) + (1 - galpha) * (dark ? 0.9 : 0.04)),
      ),
      shape: Math.min(
        cr(t.action, bg),
        cr(t.action, card),
        cr(t.plusBg, bg),
        cr(t.plusBg, card),
      ),
      shapeMin: am >= 2 ? 3 : am === 1 ? 1.4 : 0,
      togSel: cr(t.togOn, t.togTrack),
      togOn: cr(t.togOnInk, t.togOn),
      togOff: cr(t.togOff, t.togTrack),
      okText: Math.min(cr(t.sem.okText, card), cr(t.sem.okText, bg)),
      okFill: cr(t.sem.okFill, card),
      okThumb: cr(WHITE, t.sem.okFill),
      swOffThumb: cr(WHITE, t.sem.swOff),
      swOffEdge: cr(t.sem.swOffLine, card),
      fieldEdge: cr(t.sem.fieldLine, card),
      btnOffInk: cr(t.sem.btnOffInk, t.sem.btnOff),
    };
    return t;
  }

  // Soft keeps the hue, lowers the colour and stays dark enough for white text.
  function softOf(h) {
    var o = oklch(h),
      c = o[1] > 0.03 ? Math.min(o[1], 0.1) : 0.014;
    for (var L = 0.62; L > 0.3; L -= 0.005) {
      var x = fromOklch(L, c, o[2]);
      if (cr(x, WHITE) >= 4.6) return x;
    }
    return h;
  }
  var SOFT = BOLD.map(softOf);
  // Pastel set: the same 8 hues, light (L 0.91). Starters page 3.
  var PASTEL = BOLD.map(function (h) {
    return fromOklch(0.91, 0.075, oklch(h)[2]);
  });
  // Points on the colour wheel: a fixed hue offset from the main colour, light enough for black text. Harmony chips set the offset.
  var HARMONY = { close: 30, contrast: 150, opposite: 180 };
  function pointsAt(main, offset) {
    var o = oklch(main),
      c = Math.max(0.04, Math.min(0.11, 0.3 * o[1] + 0.035));
    return fromOklch(0.92, c, (o[2] + offset + 360) % 360);
  }
  function offsetOf(main, points) {
    var d = ((oklch(points)[2] - oklch(main)[2] + 540) % 360) - 180;
    return d;
  }

  // Five points suggestions: 2 warm, then colour wheel options with near-duplicates skipped.
  function pointsOptions(main, current) {
    var opts = suggest(main)
      .slice(0, 2)
      .map(function (h) {
        return { hex: h, why: "Warm accent" };
      });
    function near(a, b) {
      var x = oklch(a),
        y = oklch(b);
      return Math.abs(x[0] - y[0]) < 0.05 && hueGap(x[2], y[2]) < 25;
    }
    wheel(main).forEach(function (w) {
      if (
        opts.length < 5 &&
        !opts.some(function (o) {
          return near(o.hex, w.hex);
        })
      )
        opts.push(w);
    });
    if (
      current &&
      opts
        .map(function (x) {
          return x.hex;
        })
        .indexOf(current) === -1
    )
      opts.unshift({ hex: current, why: "Current points colour" });
    return opts;
  }

  // Colour canvas: x is the colour family (hue 0 to 360), y runs pale (0) to deep (1) at the richest colour that fits.
  var CV_TOP = 0.93,
    CV_SPAN = 0.63,
    CV_C = 0.16;
  function canvasColor(x, y) {
    return fromOklch(
      CV_TOP - Math.max(0, Math.min(1, y)) * CV_SPAN,
      CV_C,
      (((x % 1) + 1) % 1) * 360,
    );
  }
  function canvasPos(h) {
    var o = oklch(h);
    return {
      x: o[1] < 0.02 ? 0 : o[2] / 360,
      y: Math.max(0, Math.min(1, (CV_TOP - o[0]) / CV_SPAN)),
    };
  }
  // A canvas colour is usable as main and as points when every readability check passes.
  function canvasOk(h) {
    var a = failures(
        derive({ main: h, points: "#FFDF68", tone: "Warm", scheme: "light" }),
      ),
      b = failures(
        derive({ main: "#0600EC", points: h, tone: "Warm", scheme: "light" }),
      );
    var c = failures(
      derive({ main: h, points: "#FFDF68", tone: "Warm", scheme: "dark" }),
    );
    return !a && !b && !c;
  }

  // CSS variables for the storefront preview (k-phone, k-look). Fixed parts (text, success green) are not themed.
  function themeVars(st) {
    var d = derive(st),
      n =
        d.wash || st.temp != null
          ? neutralsFrom(d.bgBase)
          : neutralsOf(st.tone || "Warm", d.scheme);
    var c = st.corners == null ? 1 : st.corners;
    return {
      d: d,
      vars: {
        "--m-bg": d.bgBase,
        "--m-p": d.action,
        "--m-onp": d.onAction,
        "--m-link": d.link,
        "--m-s": d.points,
        "--m-sdeep": d.savingsIcon,
        "--m-sicon": d.coinIcon,
        "--m-ons": d.onPoints,
        "--m-surface": n[0],
        "--m-line": n[1],
        "--m-ph": n[2],
        "--m-ink": d.ink,
        "--m-muted": d.muted,
        "--m-card": d.card,
        "--m-bg0": d.bgBase,
        "--m-rk": [0.2, 1, 2][c],
        "--m-rp": [6, 1584, 1584][c],
        "--m-rb": [4, 16, 28][c],
        "--m-tex-o": d.texO,
        "--m-tex-c": d.texC,
        "--m-plus-bg": d.plusBg,
        "--m-plus-ink": d.plusInk,
        "--m-plus-sh": d.amount === 0 ? "0 1px 3px rgba(0,0,0,.18)" : "none",
        "--m-rwline": rgba(
          d.dark ? d.points : d.savingsIcon,
          d.dark ? 0.3 : 0.35,
        ),
        "--m-glow": rgba(d.points, d.dark ? 0 : 0.14),
        "--m-rwbg": mix(d.card, d.points, d.dark ? 0.08 : 0.06),
        "--m-ok-text": d.sem.okText,
        "--m-ok-fill": d.sem.okFill,
        "--m-sw-off": d.sem.swOff,
        "--m-sw-off-line": d.sem.swOffLine,
        "--m-field": d.sem.field,
        "--m-field-line": d.sem.fieldLine,
        "--m-btn-off": d.sem.btnOff,
        "--m-btn-off-ink": d.sem.btnOffInk,
        "--m-tog-track": d.togTrack,
        "--m-tog-on": d.togOn,
        "--m-tog-onink": d.togOnInk,
        "--m-tog-off": d.togOff,
        "--m-glass":
          "rgba(" +
          rgb(d.glassColor)
            .map(function (v) {
              return Math.round(v * 255);
            })
            .join(",") +
          "," +
          d.glassA.toFixed(2) +
          ")",
        "--m-headbg": d.headBg,
      },
    };
  }
  function rgba(h, a) {
    return (
      "rgba(" +
      rgb(h)
        .map(function (v) {
          return Math.round(v * 255);
        })
        .join(",") +
      "," +
      a +
      ")"
    );
  }
  function styleOf(vars) {
    return Object.keys(vars)
      .map(function (k) {
        return k + ":" + vars[k];
      })
      .join(";");
  }

  // Readability checks shown as "All readable": text on buttons, links, the coin icon on the points colour, and text on the points colour (earned banner).
  function failures(d) {
    var c = d.checks;
    return [
      c.glass >= 4.5,
      c.page >= 4.5,
      c.mainText >= 4.5,
      c.link >= 4.5,
      c.coin >= 3,
      c.pointsText >= 4.5,
      c.plus >= 3,
      c.ink >= 7,
      c.shape >= c.shapeMin - 0.01,
      c.togSel >= 1.29,
      c.togOn >= 7,
      c.togOff >= 4.5,
      c.okText >= 4.5,
      c.okFill >= 3,
      c.okThumb >= 3,
      c.swOffEdge >= 3,
      c.fieldEdge >= 3,
      c.btnOffInk >= 4.5,
    ].filter(function (x) {
      return !x;
    }).length;
  }

  globalThis.BeelyEngine = {
    PRESETS: PRESETS,
    TONE_ORDER: TONE_ORDER,
    schemeOf: schemeOf,
    mix: mix,
    canvasColor: canvasColor,
    canvasPos: canvasPos,
    canvasOk: canvasOk,
    LOGO: LOGO,
    BOLD: BOLD,
    SOFT: SOFT,
    TONES: TONES,
    SURF: SURF,
    bgOf: bgOf,
    bgFrom: bgFrom,
    bgOfSt: bgOfSt,
    LOOKBG: LOOKBG,
    neutralsOf: neutralsOf,
    neutralsFrom: neutralsFrom,
    texColor: texColor,
    safeStrength: safeStrength,
    isDark: isDark,
    WHITE: WHITE,
    BLACK: BLACK,
    cr: cr,
    oklch: oklch,
    fromOklch: fromOklch,
    deepen: deepen,
    textOn: textOn,
    hueGap: hueGap,
    PASTEL: PASTEL,
    HARMONY: HARMONY,
    pointsAt: pointsAt,
    offsetOf: offsetOf,
    suggest: suggest,
    wheel: wheel,
    softOf: softOf,
    derive: derive,
    pointsOptions: pointsOptions,
    themeVars: themeVars,
    styleOf: styleOf,
    failures: failures,
  };
})();

export const engine = globalThis.BeelyEngine;
