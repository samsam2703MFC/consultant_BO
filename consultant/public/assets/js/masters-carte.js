/* Franchisés Master — la carte des codes postaux (03/12/2026), partagée par le cockpit (Zones & cheptels) et la page du
 * Master (/masterzone/). Les contours sont ceux du CRM (dépôt atelier-espace-candidat : public/geo/codes_postaux.geojson,
 * un polygone de Voronoï par code postal) et les communes sa table bpost (cpBelgique.data.ts → assets/geo/cp_belgique.json) :
 * la même technique que la zone de chalandise d'un emplacement. Un SVG, sans fond de carte ni service extérieur.
 *
 *   geoCharger(base)    lit les deux fichiers une fois ; geoPret() les rend ensuite sans attendre
 *   carteSvg(G, o)      le dessin : zones des Masters, zones de chalandise, magasins, cadré sur o.cadre
 *   cpsCercle / cpsCommune / cpsProvince : les outils de sélection du CRM */

let GEO = null, PROMESSE = null;

const polysDe = g => (g.type === 'Polygon' ? [g.coordinates] : g.coordinates);

/** Le centre d'un ensemble de polygones (moyenne pondérée des anneaux extérieurs) : [lat, lng]. */
function centre(polys){
  let A = 0, X = 0, Y = 0;
  for (const p of polys) {
    const r = p[0];
    for (let i = 0; i < r.length - 1; i++) { const [x0, y0] = r[i], [x1, y1] = r[i + 1], c = x0 * y1 - x1 * y0; A += c; X += (x0 + x1) * c; Y += (y0 + y1) * c; }
  }
  if (!A) { const r = polys[0][0]; return [r[0][1], r[0][0]]; }
  return [Y / (3 * A), X / (3 * A)];
}
function boite(polys){
  const b = [Infinity, Infinity, -Infinity, -Infinity];   // lng0, lat0, lng1, lat1
  for (const p of polys) for (const r of p) for (const [x, y] of r) { if (x < b[0]) b[0] = x; if (y < b[1]) b[1] = y; if (x > b[2]) b[2] = x; if (y > b[3]) b[3] = y; }
  return b;
}

function preparer(geo, cpb){
  const feats = [];
  for (const f of geo.features || []) {
    const cp = String((f.properties || {}).postcode || '');
    if (!/^\d{4}$/.test(cp) || !f.geometry) { continue; }
    const polys = polysDe(f.geometry);
    feats.push({ cp, polys, centre: centre(polys), bb: boite(polys) });
  }
  const parCp = {};
  for (const f of feats) { parCp[f.cp] = f; }
  return { feats, parCp, communes: cpb.cp || {}, provinces: cpb.provinces || [] };
}

export function geoCharger(base){
  if (GEO) { return Promise.resolve(GEO); }
  if (!PROMESSE) {
    const b = base || 'assets/geo/';
    PROMESSE = Promise.all([fetch(b + 'codes_postaux.geojson').then(r => r.json()), fetch(b + 'cp_belgique.json').then(r => r.json())])
      .then(([g, c]) => (GEO = preparer(g, c)))
      .catch(e => { PROMESSE = null; throw e; });
  }
  return PROMESSE;
}
export function geoPret(){ return GEO; }

export const commune = (G, cp) => ((G.communes[cp] || [])[1] || '');
export const province = (G, cp) => { const c = G.communes[cp]; return c ? (G.provinces[c[0]] || '') : ''; };

/** La distance entre deux points [lat, lng], en km. */
export function km(a, b){
  const r = Math.PI / 180, h = Math.sin((b[0] - a[0]) * r / 2) ** 2 + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin((b[1] - a[1]) * r / 2) ** 2;
  return 2 * 6371 * Math.asin(Math.sqrt(h));
}
/** Les codes dont le centre est à moins de `rayon` km du centre de `cp`. */
export function cpsCercle(G, cp, rayon){
  const c = G.parCp[cp];
  return c ? G.feats.filter(f => km(c.centre, f.centre) <= rayon).map(f => f.cp) : [];
}
/** Les codes de la commune de `cp` (la commune principale de la table bpost). */
export function cpsCommune(G, cp){
  const n = commune(G, cp);
  return n ? G.feats.filter(f => commune(G, f.cp) === n).map(f => f.cp) : [cp];
}
/** Les codes de la province de `cp`. */
export function cpsProvince(G, cp){
  const c = G.communes[cp];
  return c ? G.feats.filter(f => (G.communes[f.cp] || [])[0] === c[0]).map(f => f.cp) : [cp];
}

const hexRgba = (h, a) => { const n = parseInt(String(h || '#7a736a').slice(1), 16); return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${a})`; };
const escS = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

/**
 * Le dessin. o : {
 *   cadre: [cp…]         les codes à montrer en entier (sinon tous ceux des zones et des magasins) ; marge : en degrés
 *   zones: [{id, couleur, cps: [cp…], edition}]          les zones des Masters (l'édition les peint plus fort)
 *   chalandises: [{cps: [cp…]}]                         les zones de chalandise des magasins, en tirets
 *   points: [{cp, nom, couleur, creux, pilote}]        les magasins (creux : à ouvrir ; pilote : la boule en or)
 *   clic: 'data-h="…"'                                  rend chaque code cliquable (son attribut data-cp)
 *   largeur }
 */
/** La boule en or du magasin pilote : un dégradé, posé une fois par carte qui en a une. */
const OR = '<defs><radialGradient id="mzOr" cx="35%" cy="32%" r="70%"><stop offset="0" stop-color="#FFF4B8"/><stop offset=".45" stop-color="#E2B23A"/><stop offset="1" stop-color="#9A6E12"/></radialGradient></defs>';

export function carteSvg(G, o){
  o = o || {};
  const L = o.largeur || 760;
  const zones = o.zones || [], chal = o.chalandises || [], pts = o.points || [];
  let cadre = (o.cadre || []).filter(cp => G.parCp[cp]);
  if (!cadre.length) { cadre = [].concat(...zones.map(z => z.cps), ...chal.map(c => c.cps), pts.map(p => p.cp)).filter(cp => G.parCp[cp]); }
  let b = [Infinity, Infinity, -Infinity, -Infinity];
  for (const cp of cadre) { const x = G.parCp[cp].bb; b = [Math.min(b[0], x[0]), Math.min(b[1], x[1]), Math.max(b[2], x[2]), Math.max(b[3], x[3])]; }
  if (!isFinite(b[0])) { b = [2.55, 49.5, 6.4, 51.5]; }   // la Belgique
  const m = o.marge != null ? o.marge : 0.04;
  b = [b[0] - m, b[1] - m * 0.7, b[2] + m, b[3] + m * 0.7];
  const COS = Math.cos(((b[1] + b[3]) / 2) * Math.PI / 180);
  // Ni trop haute ni trop plate : le cadre s'élargit plutôt que d'écraser la carte.
  let ratio = (b[3] - b[1]) / ((b[2] - b[0]) * COS);
  if (ratio > 0.95) { const w = (b[3] - b[1]) / 0.95 / COS, c = (b[0] + b[2]) / 2; b[0] = c - w / 2; b[2] = c + w / 2; ratio = 0.95; }
  if (ratio < 0.5) { const h = (b[2] - b[0]) * COS * 0.5, c = (b[1] + b[3]) / 2; b[1] = c - h / 2; b[3] = c + h / 2; ratio = 0.5; }
  const S = L / ((b[2] - b[0]) * COS), H = Math.round((b[3] - b[1]) * S);
  const px = (lng, lat) => ((lng - b[0]) * COS * S).toFixed(1) + ' ' + ((b[3] - lat) * S).toFixed(1);
  const chemin = polys => polys.map(p => p.map(r => 'M' + r.map(([x, y]) => px(x, y)).join('L') + 'Z').join('')).join('');
  const vis = G.feats.filter(f => f.bb[2] >= b[0] && f.bb[0] <= b[2] && f.bb[3] >= b[1] && f.bb[1] <= b[3]);
  const zoneDe = {};
  for (const z of zones) { for (const cp of z.cps) { zoneDe[cp] = z; } }
  const fond = vis.map(f => {
    const z = zoneDe[f.cp];
    const attr = o.clic ? ` data-cp="${f.cp}" class="mzc"` : '';
    const titre = `<title>${f.cp} ${escS(commune(G, f.cp))}${z && z.nom ? ' · ' + escS(z.nom) : ''}</title>`;
    if (z) { return `<path d="${chemin(f.polys)}" fill="${hexRgba(z.couleur, z.edition ? 0.36 : 0.16)}" stroke="${z.edition ? '#fff' : hexRgba(z.couleur, 0.16)}" stroke-width="${z.edition ? 0.9 : 0.6}"${attr}>${titre}</path>`; }
    return `<path d="${chemin(f.polys)}" fill="#F4EFE8" stroke="#E1D8CC" stroke-width=".6"${attr}>${titre}</path>`;
  }).join('');
  // Le bord d'un ensemble de codes : les côtés qu'un seul code porte (bordZone du CRM).
  const bord = cps => {
    const cle = p => p[0].toFixed(5) + ',' + p[1].toFixed(5), cotes = new Map();
    for (const cp of cps) {
      const f = G.parCp[cp]; if (!f) { continue; }
      for (const p of f.polys) for (const r of p) for (let i = 0; i < r.length - 1; i++) {
        const ka = cle(r[i]), kb = cle(r[i + 1]), k = ka < kb ? ka + '|' + kb : kb + '|' + ka, e = cotes.get(k);
        if (e) { e.n++; } else { cotes.set(k, { n: 1, a: r[i], b: r[i + 1] }); }
      }
    }
    return [...cotes.values()].filter(e => e.n === 1).map(e => 'M' + px(...e.a) + 'L' + px(...e.b)).join('');
  };
  const bords = zones.filter(z => z.cps.length).map(z => `<path d="${bord(z.cps)}" fill="none" stroke="${z.couleur}" stroke-width="${z.edition ? 2.6 : 2}" stroke-linecap="round" pointer-events="none"/>`).join('');
  const tirets = chal.filter(c => c.cps.length).map(c => `<path d="${bord(c.cps)}" fill="none" stroke="#3a3530" stroke-opacity=".7" stroke-width="1.3" stroke-dasharray="4 3" pointer-events="none"/>`).join('');
  const points = pts.filter(p => G.parCp[p.cp]).map(p => {
    const [la, ln] = G.parCp[p.cp].centre, xy = px(ln, la).split(' ').map(Number);
    // Le magasin pilote d'un Master : une boule en or cerclée de sa couleur. Un magasin à ouvrir : un cercle creux.
    const rond = p.pilote ? `<circle cx="${xy[0]}" cy="${xy[1]}" r="8.5" fill="url(#mzOr)" stroke="${p.couleur || '#7a736a'}" stroke-width="2.2"/>`
      : p.creux ? `<circle cx="${xy[0]}" cy="${xy[1]}" r="5.5" fill="#fff" stroke="${p.couleur || '#7a736a'}" stroke-width="2.6"/>`
      : `<circle cx="${xy[0]}" cy="${xy[1]}" r="6.5" fill="${p.couleur || '#7a736a'}" stroke="#fff" stroke-width="2.2"/>`;
    return `<g pointer-events="none">${rond}
      <text x="${xy[0] + 10}" y="${xy[1] + 4}" font-size="12.5" font-weight="700" fill="#1c1a17" paint-order="stroke" stroke="#fff" stroke-width="3.5">${escS(p.nom)}</text></g>`;
  }).join('');
  return `<svg class="mz-svg" viewBox="0 0 ${L} ${H}" xmlns="http://www.w3.org/2000/svg" font-family="Gotham, system-ui, sans-serif"${o.clic ? ' ' + o.clic : ''}>${pts.some(p => p.pilote) ? OR : ''}${fond}${bords}${tirets}${points}</svg>`;
}
