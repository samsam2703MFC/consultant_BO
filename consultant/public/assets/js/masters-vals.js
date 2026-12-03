/* Cockpit CEO — Franchisés Master (03/12/2026 ; maquette consultant/docs/maquettes/franchises-master, validée par Sam :
 * « fais-moi les vraies pages »). Deux écrans, une section du rail :
 *   Zones & cheptels (masterZones) : la carte des zones et des zones de chalandise, les Masters et leurs magasins (CA moyen,
 *     montant de la redevance au taux plein), la fiche d'un Master, l'éditeur de zone (les outils du CRM : cercle, commune,
 *     province, à la main), le lien personnel de sa page /masterzone/ ;
 *   Rémunération (masterRemu) : la redevance du mois critère par critère (paliers), ce que la marque demande (tâches faites
 *     et pas faites), les actions fantômes (valeur du réseau, prime de 1 ‰) et les réglages.
 * Serveur : consultant/src/masters.php. Gabarit : masters-tpl.js. Carte : masters-carte.js. */
import { readOne, write } from './api.js';
import { geoCharger, geoPret, carteSvg, cpsCercle, cpsCommune, cpsProvince, commune } from './masters-carte.js';

const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/[  ]/g, ' ');
const eur = v => v == null ? '—' : nf(v, 0) + ' €';
const virg = v => String(v).replace('.', ',');
const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const moisNom = m => m ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : '';
const CRIT = { google: 'Google', taches: 'Tâches', objectif: 'Objectif', visites: 'Visites' };
const UNITE = { google: '', taches: ' %', objectif: ' %', visites: ' %' };
const num = v => { const x = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isNaN(x) ? null : x; };

/** « note ≥ 4,5 » quand un critère est en tout ou rien ; sinon « ≥ 100 % → 100 % · ≥ 90 % → 90 % … ». */
export function paliersTxt(c){
  if (c.paliers.length === 1 && c.paliers[0][1] === 100) { return (c.k === 'google' ? 'note ' : '') + '≥ ' + virg(c.paliers[0][0]) + UNITE[c.k]; }
  return c.paliers.map(([s, p]) => '≥ ' + virg(s) + UNITE[c.k] + ' → ' + p + ' %').join(' · ');
}
export const reglesTxt = R => R.criteres.map(c => CRIT[c.k] + ' ' + c.poids + ' % (' + paliersTxt(c) + ')').join(' · ');

function charger(app, frais){
  const S = app.state, mois = S.mzMois || '';
  const L = S.mzL;
  if (!frais && L && (L.chargement || (L.d && L.mois === mois))) { return; }
  app.setState({ mzL: { chargement: true, mois, d: L ? L.d : null } });
  readOne('/masters' + (mois ? '?mois=' + mois : '')).then(d => app.setState({ mzL: { chargement: false, mois, d: d || { error: 'injoignable' } } }));
}
function chargerGeo(app){
  if (geoPret() || app._mzGeo) { return; }
  app._mzGeo = true;
  geoCharger('assets/geo/').then(() => app.setState({ mzGeoOk: true })).catch(() => { app._mzGeo = false; app.setState({ mzGeoErr: true }); });
}
const envoyer = (app, m, p, corps) => write(app.source || 'api', m, p, corps);

/** La case d'un critère : la mesure, et dessous les points gagnés sur le poids. ok : toute la part ; part : une partie ; ko : rien. */
function caseCrit(m, k){
  const c = m.criteres[k];
  const txt = k === 'google' ? (m.google.note == null ? 'pas de note' : virg(m.google.note))
    : k === 'taches' ? (m.taches.taux == null ? 'pas de relevé' : m.taches.taux + ' %')
      : k === 'objectif' ? (m.objectifPct == null ? 'pas de budget' : m.objectifPct + ' %')
        : (m.visites.attendu ? m.visites.faites + ' / ' + m.visites.attendu : 'aucune attendue');
  return { txt, sous: virg(c.points) + ' / ' + c.poids, cls: c.obtenu === 100 ? 'ok' : (c.obtenu > 0 ? 'part' : 'ko') };
}

export function valsMasters(app, c, ecran){
  const S = app.state;
  charger(app, false);
  chargerGeo(app);
  const LL = S.mzL || {};
  const D = LL.d && !LL.d.error ? LL.d : null;
  const v = { ecran, chargement: !!LL.chargement && !D, relecture: !!LL.chargement,
    erreur: LL.d && LL.d.error ? (LL.d.error === 'injoignable' ? 'Le serveur du cockpit n’a pas répondu : réessayez dans un instant.' : LL.d.error) : null };
  c.mst = v;
  if (!D) { return; }
  const G = geoPret();
  const MS = {}; D.masters.forEach(x => { MS[x.id] = x; });
  const MG = {}; D.magasins.forEach(m => { MG[m.id] = m; });
  const R = D.reglages;
  // Le mois : les 12 derniers mois clos et le mois en cours.
  const auj = new Date(), mois = [];
  for (let i = 0; i < 13; i++) { const d = new Date(auj.getFullYear(), auj.getMonth() - i, 1); mois.push(d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0')); }
  v.mois = { nom: moisNom(D.mois), options: mois.map(m => ({ val: m, nom: moisNom(m) + (m === mois[0] ? ' (en cours)' : ''), on: m === D.mois })),
    choisir: e => { app.setState({ mzMois: e.target.value }); setTimeout(() => charger(app, true), 0); } };
  v.relire = () => charger(app, true);
  v.msg = S.mzMsg || null;
  v.fermerMsg = () => app.setState({ mzMsg: null });
  v.carteErr = !!S.mzGeoErr;
  const points = D.magasins.filter(m => m.cp).map(m => ({ cp: m.cp, nom: m.court, couleur: m.master ? MS[m.master].couleur : '#7a736a' }));
  const cpTxt = cp => cp ? cp + (G ? ' ' + commune(G, cp) : '') : 'code postal inconnu';

  if (ecran === 'zones') { valsZones(app, v, D, G, MS, MG, points, cpTxt); return; }
  valsRemu(app, v, D, MS, MG, R);
}

/* --- Zones & cheptels ---------------------------------------------------------------------------------------------- */

function valsZones(app, v, D, G, MS, MG, points, cpTxt){
  const S = app.state;
  const Z = v.zones = {};
  const ed = S.mzEd;
  if (ed) { valsEdition(app, v, D, G, MS, MG, points, cpTxt, ed); return; }
  Z.carte = G ? carteSvg(G, { zones: D.masters.map(x => ({ id: x.id, nom: x.nom, couleur: x.couleur, cps: x.cps.map(y => y.cp) })),
    chalandises: D.magasins.map(m => ({ cps: m.chalandise.map(y => y.cp) })), points, cadre: [].concat(...D.masters.map(x => x.cps.map(y => y.cp)), points.map(p => p.cp)), marge: 0.06 }) : null;
  Z.legende = D.masters.map(x => ({ couleur: x.couleur, nom: x.nom }));
  Z.horsZone = D.magasins.some(m => !m.master);
  Z.ajouter = () => app.setState({ mzForm: { id: null, nom: '', email: '', region: '', couleur: '', taux: '' }, mzMsg: null });
  const taux = x => x.taux;
  const lignes = [];
  let tMoy = 0, tMois = 0;
  for (const x of D.masters) {
    const mags = x.magasins.map(id => MG[id]);
    const moisM = x.caMoyen * taux(x) / 100;
    tMoy += x.caMoyen; tMois += moisM;
    lignes.push({ groupe: true, couleur: x.couleur, nom: x.nom, region: x.region, codes: x.cps.length, taux: virg(x.taux) + ' %' + (x.tauxPropre ? '' : ''),
      caMoyen: eur(x.caMoyen), mois: eur(moisM), an: eur(moisM * 12),
      fiche: () => app.setState({ mzForm: { id: x.id, nom: x.nom, email: x.email || '', region: x.region || '', couleur: x.couleur || '', taux: x.tauxPropre ? virg(x.taux) : '' }, mzMsg: null }),
      zone: () => app.setState({ mzEd: { type: 'master', id: x.id, nom: x.nom, couleur: x.couleur, cps: Object.fromEntries(x.cps.map(y => [y.cp, y.origine])), outil: 'cercle', km: 10, marge: 0.1 }, mzMsg: null }),
      lien: () => {
        const url = location.origin + '/masterzone/?m=' + x.id + '&jeton=' + x.jeton;
        const fini = ok => app.setState({ mzMsg: { ok: true, txt: (ok ? 'Lien copié' : 'Lien') + ' pour ' + x.nom + ' : ', lien: url } });
        if (navigator.clipboard) { navigator.clipboard.writeText(url).then(() => fini(true), () => fini(false)); } else { fini(false); }
      },
      retirer: () => {
        if (!window.confirm('Retirer ' + x.nom + ' ? Sa zone est libérée et ses magasins sortent de son cheptel.')) { return; }
        envoyer(app, 'POST', '/masters/' + x.id + '/retirer', {}).then(r => { app.setState({ mzMsg: r.ok ? { ok: true, txt: x.nom + ' est retiré.' } : { ok: false, txt: r.error } }); if (r.ok) { charger(app, true); } });
      } });
    if (!mags.length) { lignes.push({ vide: true, txt: x.cps.length ? 'Aucun magasin dans cette zone pour l’instant.' : 'Pas encore de zone : « Zone » pour la dessiner.' }); }
    for (const m of mags) { lignes.push(ligneMag(app, m, x, cpTxt)); }
  }
  const hors = D.magasins.filter(m => !m.master);
  if (hors.length) {
    lignes.push({ groupe: true, hors: true, nom: 'Hors zone Master', couleur: '#7a736a' });
    for (const m of hors) { lignes.push(ligneMag(app, m, null, cpTxt)); }
  }
  Z.lignes = lignes;
  Z.total = { caMoyen: eur(tMoy), mois: eur(tMois), an: eur(tMois * 12) };
  Z.form = formMaster(app);
}

function ligneMag(app, m, x, cpTxt){
  const moisM = x ? m.caMoyen * x.taux / 100 : null;
  return { nom: m.court, cp: cpTxt(m.cp), caMoyen: eur(m.caMoyen), sur: m.moisMoyenne && m.moisMoyenne < 12 ? 'sur ' + m.moisMoyenne + ' mois' : '',
    taux: x ? virg(x.taux) + ' %' : '—', mois: x ? eur(moisM) : '—', an: x ? eur(moisM * 12) : '—',
    tfb: m.tauxTfb != null ? 'TF Buddy : ' + virg(m.tauxTfb) + ' %' : '',
    chalandise: m.chalandise.length ? m.chalandise.length + (m.chalandise.length > 1 ? ' codes' : ' code') : 'à dessiner',
    dessiner: () => app.setState({ mzEd: { type: 'chalandise', id: m.id, nom: m.court, couleur: '#3A3530', cps: Object.fromEntries(m.chalandise.map(y => [y.cp, y.origine])), outil: 'cercle', km: 8, marge: 0.08, cpMag: m.cp }, mzMsg: null }) };
}

function formMaster(app){
  const F = app.state.mzForm;
  if (!F) { return null; }
  const poser = k => e => app.setState({ mzForm: Object.assign({}, app.state.mzForm, { [k]: e.target.value, erreur: null }) });
  return { titre: F.id ? 'Modifier ' + F.nom : 'Ajouter un Master', nom: F.nom, email: F.email, region: F.region, couleur: F.couleur || '#8D1D2C', taux: F.taux, erreur: F.erreur || null, envoi: !!F.envoi,
    poserNom: poser('nom'), poserEmail: poser('email'), poserRegion: poser('region'), poserCouleur: poser('couleur'), poserTaux: poser('taux'),
    annuler: () => app.setState({ mzForm: null }),
    enregistrer: () => {
      const f = app.state.mzForm;
      if (f.envoi) { return; }
      const t = String(f.taux || '').trim();
      const corps = { nom: f.nom, email: f.email, region: f.region, couleur: f.couleur || '', taux: t === '' ? null : num(t) };
      app.setState({ mzForm: Object.assign({}, f, { envoi: true, erreur: null }) });
      envoyer(app, f.id ? 'PUT' : 'POST', f.id ? '/masters/' + f.id : '/masters', corps).then(r => {
        if (!r.ok) { app.setState({ mzForm: Object.assign({}, app.state.mzForm, { envoi: false, erreur: r.error || 'refusé' }) }); return; }
        // Un nouveau Master : sa zone se dessine aussitôt.
        app.setState({ mzForm: null, mzMsg: { ok: true, txt: f.id ? 'Fiche enregistrée.' : f.nom + ' est ajouté : dessinez sa zone.' },
          mzEd: f.id ? null : { type: 'master', id: r.id, nom: f.nom, couleur: f.couleur || '#8D1D2C', cps: {}, outil: 'cercle', km: 10, marge: 0.1 } });
        charger(app, true);
      });
    } };
}

/** L'éditeur de zone : la zone d'un Master (un code postal, un Master) ou la zone de chalandise d'un magasin. */
function valsEdition(app, v, D, G, MS, MG, points, cpTxt, ed){
  const E = v.edition = { titre: ed.type === 'master' ? 'La zone de ' + ed.nom : 'La zone de chalandise de ' + ed.nom, master: ed.type === 'master' };
  const maj = o => app.setState({ mzEd: Object.assign({}, app.state.mzEd, o) });
  const pris = {};
  if (ed.type === 'master') { for (const x of D.masters) { if (x.id !== ed.id) { for (const y of x.cps) { pris[y.cp] = x.nom; } } } }
  E.outils = [['cercle', 'Cercle'], ['commune', 'Commune'], ['province', 'Province'], ['manuel', 'À la main']].map(([k, nom]) => ({ nom, on: ed.outil === k, choisir: () => maj({ outil: k }) }));
  E.kms = ed.outil === 'cercle' ? [5, 8, 10, 15, 20].map(k => ({ nom: k + ' km', on: ed.km === k, choisir: () => maj({ km: k }) })) : null;
  E.aide = { cercle: 'Cliquez le centre : les codes postaux dont le centre est dans le cercle s’ajoutent.', commune: 'Cliquez un code : toute sa commune s’ajoute, ou se retire si elle y est déjà.',
    province: 'Cliquez un code : toute sa province s’ajoute, ou se retire si elle y est déjà.', manuel: 'Cliquez un code pour l’ajouter ou le retirer.' }[ed.outil];
  // Le clic sur la carte : l'outil choisi, et jamais un code déjà pris par un autre Master.
  const clic = e => {
    const el = e.target && e.target.closest ? e.target.closest('[data-cp]') : null;
    if (!el || !G) { return; }
    const cp = el.getAttribute('data-cp'), cur = Object.assign({}, app.state.mzEd.cps), o = app.state.mzEd;
    let L = [cp];
    if (o.outil === 'cercle') { L = cpsCercle(G, cp, o.km); }
    if (o.outil === 'commune') { L = cpsCommune(G, cp); }
    if (o.outil === 'province') { L = cpsProvince(G, cp); }
    const refuses = L.filter(x => pris[x]);
    L = L.filter(x => !pris[x]);
    const tous = L.length && L.every(x => cur[x]);
    if (o.outil === 'manuel' || o.outil === 'commune' || o.outil === 'province') {
      if (tous) { L.forEach(x => { delete cur[x]; }); } else { L.forEach(x => { if (!cur[x]) { cur[x] = o.outil; } }); }
    } else { L.forEach(x => { if (!cur[x]) { cur[x] = 'cercle'; } }); }
    maj({ cps: cur, conflits: refuses.length ? refuses.map(x => ({ cp: x, master: pris[x] })) : null, erreur: null });
  };
  const sel = Object.keys(ed.cps).sort();
  const autres = D.masters.filter(x => x.id !== ed.id).map(x => ({ id: x.id, nom: x.nom, couleur: x.couleur, cps: x.cps.map(y => y.cp) }));
  const zones = (ed.type === 'master' ? autres : D.masters.map(x => ({ id: x.id, nom: x.nom, couleur: x.couleur, cps: x.cps.map(y => y.cp) })))
    .concat([{ id: 'ed', nom: ed.type === 'master' ? ed.nom : 'chalandise', couleur: ed.couleur, cps: sel, edition: true }]);
  const cadre = sel.length ? sel.concat(ed.cpMag ? [ed.cpMag] : []) : points.map(p => p.cp);
  E.carte = G ? carteSvg(G, { zones, points, cadre, marge: ed.marge, clic: '__CLIC__' }) : null;
  E.clic = clic;
  E.elargir = () => maj({ marge: Math.min(2, (app.state.mzEd.marge || 0.1) + 0.15) });
  E.resserrer = ed.marge > 0.1 ? () => maj({ marge: Math.max(0.05, ed.marge - 0.15) }) : null;
  E.effacer = sel.length ? () => maj({ cps: {}, conflits: null }) : null;
  E.n = sel.length;
  E.conflits = (ed.conflits || []).slice(0, 6).map(x => x.cp + ' ' + (G ? commune(G, x.cp) : '') + ' est déjà dans la zone de ' + x.master);
  E.nConflits = (ed.conflits || []).length;
  E.codes = sel.slice(0, 40).map(cp => ({ cp, commune: G ? commune(G, cp) : '', origine: ed.cps[cp], retirer: () => { const cur = Object.assign({}, app.state.mzEd.cps); delete cur[cp]; maj({ cps: cur }); } }));
  E.reste = Math.max(0, sel.length - 40);
  if (ed.type === 'master') {
    const mags = D.magasins.filter(m => m.cp && ed.cps[m.cp]);
    const x = MS[ed.id];
    const taux = x ? x.taux : D.reglages.taux, moy = mags.reduce((a, m) => a + m.caMoyen, 0);
    E.cheptel = { noms: mags.map(m => m.court).join(', ') || 'aucun magasin', caMoyen: eur(moy), mois: eur(moy * taux / 100), taux: virg(taux) + ' %' };
  }
  E.erreur = ed.erreur || null;
  E.envoi = !!ed.envoi;
  E.annuler = () => app.setState({ mzEd: null });
  E.enregistrer = () => {
    const o = app.state.mzEd;
    if (o.envoi) { return; }
    maj({ envoi: true, erreur: null });
    const chemin = o.type === 'master' ? '/masters/' + o.id + '/zone' : '/masters/chalandise/' + o.id;
    envoyer(app, 'PUT', chemin, { cps: Object.keys(o.cps).sort().map(cp => ({ cp, origine: o.cps[cp] })) }).then(r => {
      if (!r.ok) { maj({ envoi: false, erreur: r.error || 'refusé', conflits: r.conflits || app.state.mzEd.conflits }); return; }
      app.setState({ mzEd: null, mzMsg: { ok: true, txt: (o.type === 'master' ? 'Zone de ' : 'Zone de chalandise de ') + o.nom + ' enregistrée : ' + r.codes + ' codes postaux.' } });
      charger(app, true);
    });
  };
}

/* --- Rémunération ---------------------------------------------------------------------------------------------------- */

function valsRemu(app, v, D, MS, MG, R){
  const S = app.state;
  const Rm = v.remu = { regles: reglesTxt(R), taux: virg(R.taux) + ' %' };
  const lignes = [];
  let tCa = 0, tRed = 0, tMax = 0;
  for (const x of D.masters) {
    lignes.push({ groupe: true, couleur: x.couleur, nom: x.nom, region: x.region, taux: virg(x.taux) + ' %', redevance: eur(x.redevance), max: eur(x.redevanceMax) });
    tRed += x.redevance; tMax += x.redevanceMax;
    for (const id of x.magasins) {
      const m = MG[id];
      tCa += m.caHt || 0;
      lignes.push({ nom: m.court, ca: eur(m.caHt), crit: ['google', 'taches', 'objectif', 'visites'].map(k => caseCrit(m, k)),
        part: virg(m.part) + ' %', partCls: m.part >= 100 ? 'ok' : 'part', redevance: eur(m.redevance), max: eur(m.redevanceMax) });
    }
  }
  Rm.lignes = lignes;
  Rm.total = { ca: eur(tCa), redevance: eur(tRed), max: eur(tMax) };
  Rm.vide = !D.masters.length;
  Rm.horsZone = D.magasins.filter(m => !m.master).map(m => m.court).join(', ');
  Rm.mois = moisNom(D.mois);
  Rm.couverture = D.tachesJours && D.tachesJours.total ? (D.tachesJours.releves < D.tachesJours.total ? 'Tâches relevées sur ' + D.tachesJours.releves + ' jours du mois sur ' + D.tachesJours.total + '.' : '') : '';
  // Ce que la marque demande : toutes les tâches du mois, magasin par magasin.
  Rm.demandes = D.magasins.slice().sort((a, b) => (a.taches.taux == null) - (b.taches.taux == null) || (a.taches.taux || 0) - (b.taches.taux || 0)).map(m => ({
    nom: m.court, master: m.master ? MS[m.master].nom : 'hors zone', couleur: m.master ? MS[m.master].couleur : '#7a736a',
    attendues: m.taches.attendues || '—', faites: m.taches.attendues ? m.taches.faites : '—', pasFaites: m.taches.pasFaites || 0,
    taux: m.taches.taux == null ? 'pas de relevé' : m.taches.taux + ' %', cls: m.taches.taux == null ? 'mu' : (m.criteres.taches.obtenu === 100 ? 'ok' : (m.criteres.taches.obtenu > 0 ? 'part' : 'ko')),
    manquees: m.taches.manquees.slice(0, 3).map(([n, k]) => n + ' × ' + k).join(' · ') || (m.taches.attendues ? 'tout est fait' : '') }));
  Rm.tacheFaite = R.tacheFaite === 'controlee' ? 'rendue et notée 3/5 ou plus au contrôle' : 'rendue dans le panel (photo, note ou statut fait)';
  // Les actions fantômes.
  const V = D.reseau;
  Rm.fantomes = { multiple: virg(R.multiple), pourMille: virg(R.primePourMille), reseau: eur(V.valeur), ca12: eur(V.ca12), prime: eur(V.prime), n: V.magasins,
    total: eur(V.prime * D.masters.length), versee: R.primeVersee === 'sortie' ? 'à la sortie du Master' : 'chaque année',
    magasins: D.magasins.slice().sort((a, b) => b.valeur - a.valeur).map(m => ({ nom: m.court, couleur: m.master ? MS[m.master].couleur : '#7a736a', master: m.master ? MS[m.master].nom : 'hors zone Master',
      ca12: eur(m.ca12), sur: m.moisMoyenne < 12 ? 'annualisé (' + m.moisMoyenne + ' mois)' : '12 mois', valeur: eur(m.valeur), part: V.valeur ? Math.round(m.valeur / V.valeur * 100) + ' %' : '—' })),
    masters: D.masters.map(x => ({ nom: x.nom, couleur: x.couleur, mags: x.magasins.map(id => MG[id].court).join(', ') || '—', valeur: eur(x.valeurCheptel), part: x.partReseau + ' %', prime: eur(x.prime) })) };
  Rm.reglages = valsReglages(app, D);
  Rm.ouvrirReglages = S.mzReg ? null : () => app.setState({ mzReg: { r: JSON.parse(JSON.stringify(D.reglages)) } });
}

function valsReglages(app, D){
  const Rg = app.state.mzReg;
  if (!Rg) { return null; }
  const r = Rg.r;
  const maj = f => { const n = JSON.parse(JSON.stringify(app.state.mzReg.r)); f(n); app.setState({ mzReg: Object.assign({}, app.state.mzReg, { r: n, erreur: null, ok: false }) }); };
  const somme = r.criteres.reduce((a, c) => a + (num(c.poids) || 0), 0);
  return {
    taux: virg(r.taux), multiple: virg(r.multiple), prime: virg(r.primePourMille), tacheFaite: r.tacheFaite, versee: r.primeVersee,
    poserTaux: e => maj(n => { n.taux = e.target.value; }), poserMultiple: e => maj(n => { n.multiple = e.target.value; }), poserPrime: e => maj(n => { n.primePourMille = e.target.value; }),
    poserFaite: e => maj(n => { n.tacheFaite = e.target.value; }), poserVersee: e => maj(n => { n.primeVersee = e.target.value; }),
    somme, sommeOk: somme === 100,
    criteres: r.criteres.map((c, i) => ({ k: c.k, nom: CRIT[c.k], poids: c.poids, unite: UNITE[c.k], dernier: c.paliers.length ? virg(c.paliers[c.paliers.length - 1][0]) : '',
      poserPoids: e => maj(n => { n.criteres[i].poids = e.target.value; }),
      paliers: c.paliers.map((p, j) => ({ seuil: virg(p[0]), part: p[1], id: c.k + '-' + j,
        poserSeuil: e => maj(n => { n.criteres[i].paliers[j][0] = e.target.value; }),
        poserPart: e => maj(n => { n.criteres[i].paliers[j][1] = e.target.value; }),
        retirer: c.paliers.length > 1 ? () => maj(n => { n.criteres[i].paliers.splice(j, 1); }) : null })),
      ajouter: c.paliers.length < 6 ? () => maj(n => {
        const P = n.criteres[i].paliers, d = P[P.length - 1] || [100, 100];
        const pas = c.k === 'google' ? 0.2 : 10;
        P.push([Math.max(0, Math.round(((num(d[0]) || 0) - pas) * 10) / 10), Math.max(0, (num(d[1]) || 0) - 10)]);
      }) : null })),
    erreur: Rg.erreur || null, envoi: !!Rg.envoi,
    annuler: () => app.setState({ mzReg: null }),
    defaut: () => readOne('/masters/reglages').then(d => { if (d && d.defaut) { app.setState({ mzReg: { r: d.defaut } }); } }),
    enregistrer: () => {
      const g = app.state.mzReg;
      if (g.envoi) { return; }
      const n = JSON.parse(JSON.stringify(g.r));
      n.taux = num(n.taux); n.multiple = num(n.multiple); n.primePourMille = num(n.primePourMille);
      n.criteres.forEach(c => { c.poids = num(c.poids); c.paliers = c.paliers.map(p => [num(p[0]), num(p[1])]); });
      app.setState({ mzReg: Object.assign({}, g, { envoi: true, erreur: null }) });
      envoyer(app, 'PUT', '/masters/reglages', { reglages: n }).then(res => {
        if (!res.ok) { app.setState({ mzReg: Object.assign({}, app.state.mzReg, { envoi: false, erreur: res.error || 'refusé' }) }); return; }
        app.setState({ mzReg: null, mzMsg: { ok: true, txt: 'Réglages enregistrés : la rémunération est recalculée.' } });
        charger(app, true);
      });
    } };
}
