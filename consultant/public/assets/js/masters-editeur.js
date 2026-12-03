/* Franchisés Master — l'éditeur de zone sur la carte (03/12/2026), partagé par l'écran Zones & cheptels (zone d'un Master,
 * zone de chalandise d'un magasin) et l'assistant « Ajouter un Master ». Les outils du CRM : cercle (rayon en km), commune,
 * province, à la main. Un code déjà pris par un autre Master n'entre pas (il est listé en conflit).
 *
 *   editeur(G, o, poser, opts) → les valeurs du gabarit (tplEditeur de masters-tpl.js)
 *     o     : {cps: {cp: origine}, outil, km, marge, conflits}  l'état de l'édition
 *     poser : (changement) => void                            écrit l'état (setState)
 *     opts  : {pris: {cp: nom du Master}, zones: [...] (les autres zones montrées), couleur, nom, points, cadre: [cp…] } */
import { carteSvg, cpsCercle, cpsCommune, cpsProvince, commune } from './masters-carte.js';

export const OUTILS = [['cercle', 'Cercle'], ['commune', 'Commune'], ['province', 'Province'], ['manuel', 'À la main']];
const AIDE = {
  cercle: 'Cliquez le centre : les codes postaux dont le centre est dans le cercle s’ajoutent.',
  commune: 'Cliquez un code : toute sa commune s’ajoute, ou se retire si elle y est déjà.',
  province: 'Cliquez un code : toute sa province s’ajoute, ou se retire si elle y est déjà.',
  manuel: 'Cliquez un code pour l’ajouter ou le retirer.'
};

export function editeur(G, o, poser, opts){
  opts = opts || {};
  const pris = opts.pris || {};
  const E = {};
  E.outils = OUTILS.map(([k, nom]) => ({ nom, on: o.outil === k, choisir: () => poser({ outil: k }) }));
  E.kms = o.outil === 'cercle' ? [3, 5, 8, 10, 15, 20].map(k => ({ nom: k + ' km', on: o.km === k, choisir: () => poser({ km: k }) })) : null;
  E.aide = AIDE[o.outil] || AIDE.manuel;
  // Le clic sur la carte : l'outil choisi ; un code pris par un autre Master reste à lui.
  E.clic = e => {
    const el = e.target && e.target.closest ? e.target.closest('[data-cp]') : null;
    if (!el || !G) { return; }
    const cp = el.getAttribute('data-cp'), cur = Object.assign({}, o.cps);
    let L = [cp];
    if (o.outil === 'cercle') { L = cpsCercle(G, cp, o.km); }
    if (o.outil === 'commune') { L = cpsCommune(G, cp); }
    if (o.outil === 'province') { L = cpsProvince(G, cp); }
    const refuses = L.filter(x => pris[x]);
    L = L.filter(x => !pris[x]);
    if (o.outil === 'cercle') { L.forEach(x => { if (!cur[x]) { cur[x] = 'cercle'; } }); }
    else if (L.length && L.every(x => cur[x])) { L.forEach(x => { delete cur[x]; }); }
    else { L.forEach(x => { if (!cur[x]) { cur[x] = o.outil; } }); }
    poser({ cps: cur, conflits: refuses.length ? refuses.map(x => ({ cp: x, master: pris[x] })) : null });
  };
  const sel = Object.keys(o.cps).sort();
  const zones = (opts.zones || []).concat([{ id: 'ed', nom: opts.nom || '', couleur: opts.couleur || '#8D1D2C', cps: sel, edition: true }]);
  const cadre = sel.length ? sel.concat(opts.cadre || []) : (opts.cadre && opts.cadre.length ? opts.cadre : (opts.points || []).map(p => p.cp));
  E.carte = G ? carteSvg(G, { zones, chalandises: opts.chalandises || [], points: opts.points || [], cadre, marge: o.marge, clic: '__CLIC__' }) : null;
  E.elargir = () => poser({ marge: Math.min(2, (o.marge || 0.1) + 0.15) });
  E.resserrer = o.marge > 0.1 ? () => poser({ marge: Math.max(0.05, o.marge - 0.15) }) : null;
  E.effacer = sel.length ? () => poser({ cps: {}, conflits: null }) : null;
  E.n = sel.length;
  const conf = o.conflits || [];
  E.conflits = conf.slice(0, 6).map(x => x.cp + ' ' + (G ? commune(G, x.cp) : '') + ' est déjà dans la zone de ' + x.master);
  E.nConflits = conf.length;
  E.codes = sel.slice(0, 40).map(cp => ({ cp, commune: G ? commune(G, cp) : '', origine: o.cps[cp],
    retirer: () => { const cur = Object.assign({}, o.cps); delete cur[cp]; poser({ cps: cur }); } }));
  E.reste = Math.max(0, sel.length - 40);
  return E;
}

/** Les communes d'une zone, les plus grosses d'abord : « Charleroi (14 codes), Fleurus (3)… ». */
export function communesTxt(G, cps, n){
  if (!G) { return ''; }
  const c = {};
  cps.forEach(cp => { const k = commune(G, cp) || cp; c[k] = (c[k] || 0) + 1; });
  const L = Object.entries(c).sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]));
  const t = L.slice(0, n || 6).map(([k, v]) => k + (v > 1 ? ' (' + v + ')' : '')).join(', ');
  return L.length > (n || 6) ? t + ' et ' + (L.length - (n || 6)) + ' autres' : t;
}
