/* Le prototype jetable derrière la maquette : l'équipe de démo (panel/tools/videos/mocks/20_equipe.js), des conditions
 * inventées, les créneaux à tenir de la semaine du 30/11/2026, et un placement déterministe (mêmes données, même horaire).
 * Il donne à la maquette des heures, un coût et un trou qui se tiennent. Ce n'est PAS le code à livrer. */
'use strict';
const m = t => { const [h, x] = t.split(':'); return 60 * +h + +x; }, hh = x => String(Math.floor(x / 60)).padStart(2, '0') + ':' + String(x % 60).padStart(2, '0');
// dispo : 7 jours (lundi d'abord), matin puis après-midi ; O possible, S « si possible pas », J jamais.
const tout = 'OOOOOOO';
const FICHES = {
  201: { nom: 'Camille', postes: ['cpt'], taux: 15.8, mat: 'OOJOOOJ', am: 'OOJOOOJ', min: 18, max: 26, seul: true },
  202: { nom: 'Antoine', postes: ['boul', 'pat'], taux: 17.4, mat: 'OJOOOOO', am: tout, min: 16, max: 26, seul: false },
  203: { nom: 'Chloé', postes: ['pat', 'boul'], taux: 17.1, mat: 'OOOOOOS', am: tout, min: 10, max: 20, seul: false },
  204: { nom: 'David', postes: ['snack', 'cpt'], taux: 15.3, mat: 'OOOOOOS', am: 'SSSSSSS', min: 10, max: 20, seul: false },
  205: { nom: 'Emma', postes: ['cpt'], taux: 14.9, mat: 'OOOOOOS', am: 'JJJJJOO', min: 18, max: 24, seul: true, ferme: false },
  206: { nom: 'Fanny', postes: ['cpt'], taux: 17.2, mat: 'OOOOOJJ', am: 'OOJOOJJ', min: 19, max: 30, seul: true },
  207: { nom: 'Hugo', postes: ['boul'], taux: 16.8, mat: 'OOOOOOJ', am: tout, min: 10, max: 20, seul: false },
  208: { nom: 'Inès', postes: ['cpt'], taux: 12.4, mat: 'JJJJJOO', am: 'JJOJOOO', min: 8, max: 16, seul: false },
  209: { nom: 'Julien', postes: ['pat', 'snack'], taux: 16.2, mat: 'OOOOOJJ', am: tout, min: 8, max: 18, seul: false },
  210: { nom: 'Lucie', postes: ['cpt', 'snack'], taux: 14.6, mat: 'OOJOOOO', am: 'OOJOOOO', min: 15, max: 25, seul: true },
};
// Les créneaux à tenir : [section, début, fin, seul au comptoir sur ces heures ?]
const C = (s, de, a, seul) => ({ s, de: m(de), a: m(a), seul: !!seul });
const BESOINS = [
  [C('boul', '05:00', '11:00'), C('cpt', '06:45', '13:00', 1), C('cpt', '12:45', '19:15', 1)],
  [C('boul', '04:30', '09:30'), C('pat', '06:00', '10:00'), C('cpt', '06:45', '13:00', 1), C('cpt', '12:45', '19:15', 1)],
  [C('pat', '05:00', '11:00'), C('cpt', '06:45', '13:00', 1), C('cpt', '12:45', '19:15', 1)],
  [C('boul', '04:45', '09:45'), C('pat', '06:00', '10:30'), C('cpt', '06:45', '13:00', 1), C('cpt', '12:45', '19:15', 1)],
  [C('boul', '05:00', '11:00'), C('pat', '06:00', '11:00'), C('cpt', '06:45', '13:00', 1), C('cpt', '12:45', '19:15', 1)],
  [C('boul', '04:30', '10:30'), C('pat', '06:00', '11:00'), C('snack', '06:45', '11:45'), C('cpt', '06:45', '13:00', 1), C('cpt', '09:00', '13:00'), C('cpt', '12:45', '19:15', 1)],
  [C('boul', '05:00', '11:45'), C('snack', '07:00', '13:00'), C('cpt', '07:15', '13:45', 1), C('cpt', '07:15', '13:45')],
];
const CA = [1520, 1610, 1580, 1700, 1890, 2450, 2150].map(x => Math.round(x * 1.06));   // N-1 +6 % (la fausse API)
const slots = BESOINS.flatMap((L, j) => L.map(b => Object.assign({ j }, b)));
const moment = b => (b.de < 12 * 60 ? 'mat' : 'am');
/** Pourquoi cette personne ne peut pas tenir ce créneau, sans regarder le reste de la semaine ; null si elle peut. */
function motif(id, b) { const f = FICHES[id]; if (!f.postes.includes(b.s)) { return 'poste'; } if (f[moment(b)][b.j] === 'J') { return 'jamais'; } if (b.seul && !f.seul) { return 'pas seul'; } if (f.ferme === false && b.s === 'cpt' && b.a >= 19 * 60) { return 'ne ferme pas'; } return null; }
const cands = slots.map(b => Object.keys(FICHES).map(Number).filter(id => !motif(id, b)));
function cout(X) {
  let c = 0; const h = {}, J = {};
  X.forEach((id, i) => { const b = slots[i]; if (!id) { c += 1000; return; } h[id] = (h[id] || 0) + (b.a - b.de) / 60; (J[id] = J[id] || []).push(b); if (FICHES[id][moment(b)][b.j] === 'S') { c += 12; } if (FICHES[id].postes[0] !== b.s) { c += 3; } });
  for (const id of Object.keys(FICHES)) { const f = FICHES[id], x = h[id] || 0, L = (J[id] || []).sort((p, q) => p.j - q.j || p.de - q.de);
    if (x > f.max) { c += 500 + x - f.max; } if (x < f.min) { c += 6 * (f.min - x); }
    if (new Set(L.map(b => b.j)).size > 5) { c += 500; }
    for (let k = 1; k < L.length; k++) { if (L[k].j === L[k - 1].j || (L[k].j * 1440 + L[k].de) - (L[k - 1].j * 1440 + L[k - 1].a) < 660) { c += 500; } } }   // un service par jour, 11 h de repos
  return c;
}
function proposer() {
  let g = 7; const al = n => { g = (g * 48271) % 2147483647; return g % n; };   // graine fixe : le même horaire à chaque fois
  let best = null, cb = 1e9;
  for (let r = 0; r < 60; r++) {
    const X = slots.map((b, i) => (cands[i].length ? cands[i][al(cands[i].length)] : 0)); let c = cout(X), bouge = true;
    while (bouge) { bouge = false;
      for (let i = 0; i < X.length; i++) { for (const id of [...cands[i], 0]) { const o = X[i]; if (id === o) { continue; } X[i] = id; const d = cout(X); if (d < c) { c = d; bouge = true; } else { X[i] = o; } } }
      for (let i = 0; i < X.length; i++) { for (let k = i + 1; k < X.length; k++) { if (X[i] === X[k] || !cands[i].includes(X[k]) || !cands[k].includes(X[i])) { continue; } [X[i], X[k]] = [X[k], X[i]]; const d = cout(X); if (d < c) { c = d; bouge = true; } else { [X[i], X[k]] = [X[k], X[i]]; } } } }
    if (c < cb) { cb = c; best = X.slice(); }
  }
  const S = slots.map((b, i) => Object.assign({ emp: best[i] }, b));
  return { S, CA, FICHES, cout: cb, trous: S.filter(b => !b.emp).map(b => Object.assign({ pourquoi: Object.keys(FICHES).map(id => [FICHES[id].nom, motif(id, b)]).filter(x => x[1] && x[1] !== 'poste') }, b)),
    souhaits: S.filter(b => b.emp && FICHES[b.emp][moment(b)][b.j] === 'S') };
}
module.exports = { proposer, FICHES, hh, m };
if (require.main === module) { const R = proposer(); const D = ['lu', 'ma', 'me', 'je', 've', 'sa', 'di'];
  R.S.forEach(b => console.log(D[b.j], b.s, hh(b.de), hh(b.a), b.emp ? FICHES[b.emp].nom : 'TROU')); console.log(R.trous.map(t => t.pourquoi), R.souhaits.map(b => FICHES[b.emp].nom + D[b.j]));
  Object.entries(FICHES).forEach(([id, f]) => console.log(f.nom, R.S.filter(b => b.emp == id).reduce((a, b) => a + (b.a - b.de) / 60, 0), f.min + '–' + f.max)); }
