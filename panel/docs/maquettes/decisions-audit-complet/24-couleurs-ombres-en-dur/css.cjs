/* Décision 24 de l'audit complet du 05/12/2026 : lecture d'une feuille CSS, commune à relever.cjs et capturer.cjs.
 * Pas de dépendance : la feuille est découpée en règles (les blocs @media et @keyframes suivis), chaque déclaration
 * garde sa ligne, son sélecteur et le dernier commentaire de section lu avant elle. */
'use strict';

/** Les règles d'une feuille : [{ sel, media, ligne, section, decls: [{ prop, val, ligne, debut, fin }] }].
 *  `debut` / `fin` : la place de la VALEUR dans le texte d'origine (pour réécrire sans rien déplacer). */
function regles(css) {
  // Les commentaires deviennent des blancs (les sauts de ligne restent) ; on garde leur texte et leur ligne.
  const coms = []; let nu = '';
  for (let i = 0; i < css.length;) {
    if (css.startsWith('/*', i)) {
      const f = css.indexOf('*/', i + 2), fin = f < 0 ? css.length : f + 2, t = css.slice(i, fin);
      coms.push({ pos: i, ligne: ligneDe(css, i), texte: t.slice(2, -2).trim(), enTete: i === 0 || css[i - 1] === '\n' });
      nu += t.replace(/[^\n]/g, ' '); i = fin;
    } else if (css[i] === '"' || css[i] === "'") {          // une chaîne : gardée telle quelle
      let j = i + 1; while (j < css.length && css[j] !== css[i]) { if (css[j] === '\\') { j++; } j++; }
      nu += css.slice(i, j + 1); i = j + 1;
    } else { nu += css[i++]; }
  }
  const out = []; const pile = []; let debut = 0, par = 0;
  const section = pos => { let s = null; for (const c of coms) { if (c.pos > pos) { break; } if (c.enTete) { s = c; } } return s; };
  for (let i = 0; i < nu.length; i++) {
    const ch = nu[i];
    if (ch === '(') { par++; } else if (ch === ')') { par--; }
    else if (ch === '{' && par === 0) {
      const tete = nu.slice(debut, i).trim().replace(/\s+/g, ' ');
      pile.push({ tete, pos: debut + (nu.slice(debut, i).length - nu.slice(debut, i).trimStart().length), corps: i + 1 });
      debut = i + 1;
    } else if (ch === '}' && par === 0) {
      const b = pile.pop(); if (!b) { debut = i + 1; continue; }
      const dedans = nu.slice(b.corps, i);
      if (!/^@(media|supports|keyframes|-webkit-keyframes|container|layer)/.test(b.tete) && !dedans.includes('{')) {
        const parents = pile.map(x => x.tete);
        out.push({ sel: b.tete, media: parents.filter(x => x.startsWith('@')).join(' / ') || null, ligne: ligneDe(nu, b.pos),
          section: section(b.pos), decls: declarations(nu, b.corps, i) });
      }
      debut = i + 1;
    } else if (ch === ';' && par === 0 && !pile.length) { debut = i + 1; }   // @import, @charset
  }
  return out;
}
function declarations(nu, a, z) {
  const L = []; let d = a, par = 0;
  const pousser = fin => {
    const brut = nu.slice(d, fin), k = brut.indexOf(':'); if (k < 0 || !brut.trim()) { return; }
    const prop = brut.slice(0, k).trim(), v0 = d + k + 1, val = nu.slice(v0, fin);
    const g = val.length - val.trimStart().length, dr = val.length - val.trimEnd().length;
    L.push({ prop: prop.toLowerCase().startsWith('--') ? prop : prop.toLowerCase(), val: val.trim(), ligne: ligneDe(nu, d + (brut.length - brut.trimStart().length)), debut: v0 + g, fin: fin - dr });
  };
  for (let i = a; i < z; i++) {
    const ch = nu[i];
    if (ch === '(') { par++; } else if (ch === ')') { par--; }
    else if (ch === '"' || ch === "'") { let j = i + 1; while (j < z && nu[j] !== ch) { if (nu[j] === '\\') { j++; } j++; } i = j; }
    else if (ch === ';' && par === 0) { pousser(i); d = i + 1; }
  }
  pousser(z);
  return L;
}
const _lignes = new WeakMap ? new Map() : null;
function ligneDe(t, pos) {
  let idx = _lignes.get(t);
  if (!idx) { idx = [0]; for (let i = 0; i < t.length; i++) { if (t[i] === '\n') { idx.push(i + 1); } } if (_lignes.size > 4) { _lignes.clear(); } _lignes.set(t, idx); }
  let a = 0, b = idx.length - 1; while (a < b) { const m = (a + b + 1) >> 1; if (idx[m] <= pos) { a = m; } else { b = m - 1; } }
  return a + 1;
}

/* ---- Les couleurs ---------------------------------------------------------------------------------------------- */
const NOMMEES = { white: [255, 255, 255], black: [0, 0, 0], red: [255, 0, 0], green: [0, 128, 0], blue: [0, 0, 255], gray: [128, 128, 128], grey: [128, 128, 128],
  silver: [192, 192, 192], orange: [255, 165, 0], yellow: [255, 255, 0], gold: [255, 215, 0], purple: [128, 0, 128], pink: [255, 192, 203], brown: [165, 42, 42],
  navy: [0, 0, 128], teal: [0, 128, 128], maroon: [128, 0, 0], olive: [128, 128, 0], lime: [0, 255, 0], aqua: [0, 255, 255], cyan: [0, 255, 255], fuchsia: [255, 0, 255], magenta: [255, 0, 255],
  crimson: [220, 20, 60], tomato: [255, 99, 71], coral: [255, 127, 80], salmon: [250, 128, 114], khaki: [240, 230, 140], beige: [245, 245, 220], ivory: [255, 255, 240], linen: [250, 240, 230],
  whitesmoke: [245, 245, 245], gainsboro: [220, 220, 220], lightgray: [211, 211, 211], lightgrey: [211, 211, 211], darkgray: [169, 169, 169], darkgrey: [169, 169, 169], dimgray: [105, 105, 105], dimgrey: [105, 105, 105],
  firebrick: [178, 34, 34], darkred: [139, 0, 0], indianred: [205, 92, 92], seagreen: [46, 139, 87], forestgreen: [34, 139, 34], darkgreen: [0, 100, 0], steelblue: [70, 130, 180], royalblue: [65, 105, 225],
  slategray: [112, 128, 144], slategrey: [112, 128, 144], tan: [210, 180, 140], peru: [205, 133, 63], sienna: [160, 82, 45], chocolate: [210, 105, 30], goldenrod: [218, 165, 32], darkorange: [255, 140, 0], orangered: [255, 69, 0] };
const RE_COULEUR = new RegExp('#[0-9a-fA-F]{3,8}(?![0-9a-zA-Z_-])|\\b(?:rgba?|hsla?)\\(\\s*[^()]*\\)|(?<![\\w#.-])(?:' + Object.keys(NOMMEES).join('|') + ')(?![\\w-]|\\s*\\()', 'gi');

/** Les couleurs écrites en dur dans une valeur : [{ texte, i, forme, rgba: [r, g, b, a] }]. Les url(…) et les noms de
 *  variable (var(--white)) ne comptent pas ; `transparent` et `currentColor` ne sont pas des couleurs en dur. */
function couleurs(val) {
  const masque = val.replace(/url\([^)]*\)/gi, m => ' '.repeat(m.length)).replace(/var\(\s*--[\w-]+/gi, m => ' '.repeat(m.length))
    .replace(/(["'])(?:\\.|(?!\1).)*\1/g, m => ' '.repeat(m.length));
  const L = []; let m; RE_COULEUR.lastIndex = 0;
  while ((m = RE_COULEUR.exec(masque))) {
    const t = m[0]; let rgba = null, forme;
    if (t[0] === '#') { forme = 'hex'; rgba = hex(t); }
    else if (/^rgb/i.test(t)) { forme = /^rgba/i.test(t) ? 'rgba' : 'rgb'; rgba = fonctionRgb(t); }
    else if (/^hsl/i.test(t)) { forme = 'hsl'; rgba = fonctionHsl(t); }
    else { forme = 'nommée'; rgba = NOMMEES[t.toLowerCase()].concat(1); }
    if (rgba) { L.push({ texte: t, i: m.index, forme, rgba }); }
  }
  return L;
}
function hex(t) {
  const h = t.slice(1); if (![3, 4, 6, 8].includes(h.length)) { return null; }
  const p = h.length <= 4 ? h.split('').map(c => c + c) : h.match(/../g);
  const n = p.map(x => parseInt(x, 16)); return [n[0], n[1], n[2], n.length > 3 ? Math.round(n[3] / 255 * 1000) / 1000 : 1];
}
function nombres(t) { return (t.slice(t.indexOf('(') + 1, -1).match(/-?\d*\.?\d+%?/g) || []); }
function fonctionRgb(t) {
  const n = nombres(t); if (n.length < 3) { return null; }
  const c = n.slice(0, 3).map(x => x.endsWith('%') ? Math.round(parseFloat(x) * 2.55) : Math.round(parseFloat(x)));
  const a = n[3] === undefined ? 1 : n[3].endsWith('%') ? parseFloat(n[3]) / 100 : parseFloat(n[3]);
  return [c[0], c[1], c[2], a];
}
function fonctionHsl(t) {
  const n = nombres(t); if (n.length < 3) { return null; }
  const h = ((parseFloat(n[0]) % 360) + 360) % 360 / 360, s = parseFloat(n[1]) / 100, l = parseFloat(n[2]) / 100;
  const q = l < 0.5 ? l * (1 + s) : l + s - l * s, p = 2 * l - q;
  const f = x => { x = (x + 1) % 1; return x < 1 / 6 ? p + (q - p) * 6 * x : x < 1 / 2 ? q : x < 2 / 3 ? p + (q - p) * (2 / 3 - x) * 6 : p; };
  const a = n[3] === undefined ? 1 : n[3].endsWith('%') ? parseFloat(n[3]) / 100 : parseFloat(n[3]);
  return [Math.round(f(h + 1 / 3) * 255), Math.round(f(h) * 255), Math.round(f(h - 1 / 3) * 255), a];
}
const enHex = c => '#' + c.slice(0, 3).map(x => x.toString(16).padStart(2, '0')).join('').toUpperCase();

/* ---- L'écart entre deux couleurs : ΔE 2000 (CIE), sur sRGB D65 ------------------------------------------------- */
function lab(c) {
  const l = c.slice(0, 3).map(v => { v /= 255; return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
  const X = (0.4124564 * l[0] + 0.3575761 * l[1] + 0.1804375 * l[2]) / 0.95047, Y = 0.2126729 * l[0] + 0.7151522 * l[1] + 0.0721750 * l[2],
    Z = (0.0193339 * l[0] + 0.1191920 * l[1] + 0.9503041 * l[2]) / 1.08883;
  const f = t => t > 216 / 24389 ? Math.cbrt(t) : (24389 / 27 * t + 16) / 116;
  return [116 * f(Y) - 16, 500 * (f(X) - f(Y)), 200 * (f(Y) - f(Z))];
}
function deltaE(c1, c2) {
  const [L1, a1, b1] = lab(c1), [L2, a2, b2] = lab(c2), rad = Math.PI / 180, deg = 180 / Math.PI;
  const C1 = Math.hypot(a1, b1), C2 = Math.hypot(a2, b2), Cm = (C1 + C2) / 2, G = 0.5 * (1 - Math.sqrt(Math.pow(Cm, 7) / (Math.pow(Cm, 7) + Math.pow(25, 7))));
  const a1p = (1 + G) * a1, a2p = (1 + G) * a2, C1p = Math.hypot(a1p, b1), C2p = Math.hypot(a2p, b2);
  const h = (b, a) => (b === 0 && a === 0) ? 0 : ((Math.atan2(b, a) * deg) + 360) % 360, h1 = h(b1, a1p), h2 = h(b2, a2p);
  const dL = L2 - L1, dC = C2p - C1p; let dh = 0;
  if (C1p * C2p !== 0) { dh = h2 - h1; if (dh > 180) { dh -= 360; } else if (dh < -180) { dh += 360; } }
  const dH = 2 * Math.sqrt(C1p * C2p) * Math.sin(dh / 2 * rad), Lm = (L1 + L2) / 2, Cpm = (C1p + C2p) / 2;
  let hm = h1 + h2; if (C1p * C2p !== 0) { hm = Math.abs(h1 - h2) <= 180 ? (h1 + h2) / 2 : (h1 + h2 < 360 ? (h1 + h2 + 360) / 2 : (h1 + h2 - 360) / 2); }
  const T = 1 - 0.17 * Math.cos((hm - 30) * rad) + 0.24 * Math.cos(2 * hm * rad) + 0.32 * Math.cos((3 * hm + 6) * rad) - 0.20 * Math.cos((4 * hm - 63) * rad);
  const dT = 30 * Math.exp(-Math.pow((hm - 275) / 25, 2)), Rc = 2 * Math.sqrt(Math.pow(Cpm, 7) / (Math.pow(Cpm, 7) + Math.pow(25, 7)));
  const Sl = 1 + 0.015 * Math.pow(Lm - 50, 2) / Math.sqrt(20 + Math.pow(Lm - 50, 2)), Sc = 1 + 0.045 * Cpm, Sh = 1 + 0.015 * Cpm * T, Rt = -Math.sin(2 * dT * rad) * Rc;
  return Math.sqrt(Math.pow(dL / Sl, 2) + Math.pow(dC / Sc, 2) + Math.pow(dH / Sh, 2) + Rt * (dC / Sc) * (dH / Sh));
}

/** La teinte et la saturation (L*a*b*) : [chroma, angle de teinte en degrés]. */
function teinte(c) { const [, a, b] = lab(c); return [Math.hypot(a, b), ((Math.atan2(b, a) * 180 / Math.PI) + 360) % 360]; }

module.exports = { regles, couleurs, enHex, deltaE, ligneDe, teinte, lab };
