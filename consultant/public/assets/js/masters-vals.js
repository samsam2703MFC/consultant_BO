/* Cockpit CEO — Franchisés Master (03/12/2026 ; maquette consultant/docs/maquettes/franchises-master, validée par Sam :
 * « fais-moi les vraies pages »). Deux écrans, une section du rail :
 *   Zones & cheptels (masterZones) : la carte des zones et des zones de chalandise, les Masters et leurs magasins (CA moyen,
 *     1 % du mois et ce que cela fait sur l'année), la fiche d'un Master, l'éditeur de zone (les outils du CRM : cercle, commune,
 *     province, à la main), le lien personnel de sa page /masterzone/ ; l'assistant « Ajouter un Master » (le Master, sa
 *     zone et les magasins qu'elle prend, leurs zones de chalandise et les magasins à ouvrir, le récapitulatif) ; les
 *     magasins à ouvrir (pas encore dans TF Buddy : sur la carte et pour le CRM, sans chiffre) ;
 *   Rémunération (masterRemu) : le scoring du mois (note Google, % de l'objectif de CA, notes des tâches, visite de marque,
 *     par paliers ; masters-score.js), la rémunération (1 % du CA HT du mois ; 0,5 % du CA HT du trimestre si le
 *     scoring et l'objectif de CA du trimestre sont atteints), ce que la marque demande (tâches faites, pas faites, notes),
 *     les actions fantômes (valeur du réseau, prime de 1 ‰) et les réglages (v2 du 03/12/2026) ;
 *   Vue du Master (masterVue) : la page d'un Master choisi dans une liste, celle qu'il voit sur /masterzone/
 *     (masters-page.js, la même), avec son lien personnel.
 * Serveur : consultant/src/masters.php. Gabarit : masters-tpl.js. Carte : masters-carte.js. */
import { readOne, write } from './api.js';
import { geoCharger, geoPret, carteSvg, commune } from './masters-carte.js';
import { editeur, communesTxt } from './masters-editeur.js';
import { CRIT, CLES, caseCrit, reglesTxt, scoreTxt, scoreCls, annuelTxt, regleRemu, bonusInfo, conditionsBonus, reprisTxt } from './masters-score.js';
import { pageMaster, vueMaster } from './masters-page.js';
import { roleContenu, rolePdf } from './masters-role.js';

const MST_COULEURS = ['#8D1D2C', '#4B3C8C', '#2F6B5E', '#B0792A', '#3A5A8C', '#7A3E6C'];   // celles de masters.php

const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/[  ]/g, ' ');
const eur = v => v == null ? '—' : nf(v, 0) + ' €';
const virg = v => String(v).replace('.', ',');
const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const moisNom = m => m ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : '';
const num = v => { const x = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isNaN(x) ? null : x; };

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

// Le magasin qu'on tient pendant un glisser-déposer (Zones & cheptels) : pas dans l'état, qui redessinerait l'écran
// au milieu du geste.
let tenu = null;
const prendre = (m, nom, de) => e => {
  tenu = { id: m.id, cp: m.cp, nom, de, chal: m.chalandise.map(y => y.cp) };
  if (e.dataTransfer) { e.dataTransfer.setData('text/plain', m.id); e.dataTransfer.effectAllowed = 'move'; }
};

/** Lâché sur un Master (id) ou sur Hors zone Master (null) : le magasin et sa zone de chalandise changent de zone
 *  (la carte les peint à la couleur du Master), avec les magasins de ces codes. Le serveur fait le même calcul. */
function deposer(app, D, dest, nomDest){
  return e => {
    e.preventDefault();
    const t = tenu; tenu = null;
    if (!t) { return; }
    const zone = {}, nomM = {};
    for (const x of D.masters) { nomM[x.id] = x.nom; for (const y of x.cps) { zone[y.cp] = x.id; } }
    const codes = [...new Set([t.cp].concat(t.chal).filter(Boolean))];
    const bougent = dest === null ? codes.filter(cp => t.de !== null && zone[cp] === t.de) : codes.filter(cp => zone[cp] !== dest);
    if (!bougent.length) { return; }
    const pris = dest === null ? [] : bougent.filter(cp => zone[cp] != null && zone[cp] !== t.de);
    const autres = D.magasins.map(m => ({ id: m.id, cp: m.cp, nom: m.court })).concat((D.prevus || []).map(m => ({ id: m.id, cp: m.cp, nom: m.nom })))
      .filter(m => m.id !== t.id && bougent.includes(m.cp));
    const vers = dest === null ? 'sortent des zones' : 'passent dans la zone de ' + nomDest;
    const quoi = t.nom + (t.chal.length ? ' et sa zone de chalandise' : '') + ' (' + bougent.length + (bougent.length > 1 ? ' codes postaux' : ' code postal') + ')';
    if ((autres.length || pris.length) && !window.confirm(quoi + ' ' + vers + '.'
      + (autres.length ? '\nAvec ' + (autres.length > 1 ? 'les magasins ' : 'le magasin ') + autres.map(m => m.nom).join(', ') + '.' : '')
      + (pris.length ? '\nPris à un autre Master : ' + pris.map(cp => cp + ' (' + nomM[zone[cp]] + ')').join(', ') + '.' : '') + '\nContinuer ?')) { return; }
    envoyer(app, 'PUT', '/masters/magasins/' + t.id + '/master', { master: dest }).then(r => {
      app.setState({ mzMsg: r.ok ? { ok: true, txt: quoi + ' ' + vers + '.' } : { ok: false, txt: r.error || 'refusé' } });
      if (r.ok) { charger(app, true); }
    });
  };
}

export function valsMasters(app, c, ecran){
  const S = app.state;
  if (ecran === 'role') { valsRole(app, c); return; }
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
  const cpTxt = cp => cp ? cp + (G ? ' ' + commune(G, cp) : '') : 'code postal inconnu';

  if (ecran === 'zones') { valsZones(app, v, D, G, MS, MG, cpTxt); return; }
  if (ecran === 'vue') { valsVue(app, v, D, G, MS); return; }
  valsRemu(app, v, D, MS, MG, R);
}

/* --- Zones & cheptels ---------------------------------------------------------------------------------------------- */

/** Les points de la carte : les magasins ouverts (pleins) et à ouvrir (creux), à la couleur de leur Master ; son
 *  magasin pilote en boule en or. */
function pointsDe(D, MS){
  const coul = m => m.master && MS[m.master] ? MS[m.master].couleur : '#7a736a';
  const pil = m => !!(m.master && MS[m.master] && MS[m.master].pilote === m.id);
  return D.magasins.filter(m => m.cp).map(m => ({ cp: m.cp, nom: m.court, couleur: coul(m), pilote: pil(m) }))
    .concat((D.prevus || []).map(m => ({ cp: m.cp, nom: m.nom, couleur: coul(m), creux: true, pilote: pil(m) })));
}
const zonesDe = (D, sauf) => D.masters.filter(x => x.id !== sauf).map(x => ({ id: x.id, nom: x.nom, couleur: x.couleur, cps: x.cps.map(y => y.cp) }));
const prisPar = (D, sauf) => { const P = {}; D.masters.forEach(x => { if (x.id !== sauf) { x.cps.forEach(y => { P[y.cp] = x.nom; }); } }); return P; };
const moisFr = d => d ? moisNom(d.slice(0, 7)) : '';

function valsZones(app, v, D, G, MS, MG, cpTxt){
  const S = app.state;
  const points = pointsDe(D, MS);
  if (S.mzAs) { v.assistant = valsAssistant(app, D, G, MS, MG, cpTxt); return; }
  if (S.mzEd) { valsEdition(app, v, D, G, MS, points, S.mzEd); return; }
  const Z = v.zones = {};
  // Le cadre : les zones (serré), ou les provinces cochées au-dessus de la carte (toutes : la Belgique entière).
  const provs = app.state.mzProv || [], nP = G ? G.provinces.length : 0;
  const cadre = provs.length ? G.feats.filter(f => provs.includes((G.communes[f.cp] || [])[0])).map(f => f.cp)
    : [].concat(...D.masters.map(x => x.cps.map(y => y.cp)), points.map(p => p.cp));
  Z.carte = G ? carteSvg(G, { zones: zonesDe(D, null), chalandises: D.magasins.concat(D.prevus || []).map(m => ({ cps: m.chalandise.map(y => y.cp) })),
    points, cadre, marge: provs.length ? 0.03 : 0.06 }) : null;
  Z.cadres = G ? [
    { nom: 'Les zones', on: !provs.length, choisir: () => app.setState({ mzProv: [] }) },
    { nom: 'Belgique entière', on: provs.length === nP, choisir: () => app.setState({ mzProv: G.provinces.map((_, i) => i) }) }] : [];
  Z.provinces = G ? G.provinces.map((nom, i) => ({ nom, on: provs.includes(i),
    cocher: e => app.setState({ mzProv: e.target.checked ? provs.concat(i) : provs.filter(k => k !== i) }) })) : [];
  Z.legende = D.masters.map(x => ({ couleur: x.couleur, nom: x.nom }));
  Z.horsZone = D.magasins.some(m => !m.master);
  Z.aOuvrir = (D.prevus || []).length > 0;
  Z.ajouter = () => app.setState({ mzAs: nouvelAssistant(), mzMsg: null, mzForm: null, mzMag: null });
  Z.ajouterMag = () => app.setState({ mzMag: { id: null, nom: '', cp: '', adresse: '', ouverture: '' }, mzMsg: null, mzForm: null });
  const lignes = [];
  let tMoy = 0, tMois = 0;
  const prevusDe = id => (D.prevus || []).filter(m => m.master === id);
  for (const x of D.masters) {
    const mags = x.magasins.map(id => MG[id]);
    // Les magasins à ouvrir comptés (le toggle) entrent dans la rémunération prévue, à leur CA prévu.
    const moyP = x.caMoyen + (x.prevuCa || 0), moisM = moyP * x.taux / 100;
    tMoy += moyP; tMois += moisM;
    lignes.push({ groupe: true, couleur: x.couleur, nom: x.nom, region: x.region, codes: x.cps.length, taux: virg(x.taux) + ' %', deposer: deposer(app, D, x.id, x.nom),
      caMoyen: eur(moyP), mois: eur(moisM), an: eur(douze(moyP, x.taux)), bonus: eur(bonusTh(moyP, D.reglages)),
      dontPrevu: x.prevuCa ? 'dont ' + eur(x.prevuCa) + ' prévus (magasins à ouvrir comptés)' : '',
      fiche: () => app.setState({ mzForm: { id: x.id, nom: x.nom, email: x.email || '', region: x.region || '', couleur: x.couleur || '', taux: x.tauxPropre ? virg(x.taux) : '' }, mzMsg: null, mzMag: null }),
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
    const pv = prevusDe(x.id);
    if (!mags.length && !pv.length) { lignes.push({ vide: true, txt: x.cps.length ? 'Aucun magasin dans cette zone pour l’instant.' : 'Pas encore de zone : « Zone » pour la dessiner.' }); }
    for (const m of mags) { lignes.push(ligneMag(app, m, x, cpTxt, D.reglages)); }
    for (const m of pv) { lignes.push(lignePrevu(app, m, cpTxt, x, D)); }
  }
  const hors = D.magasins.filter(m => !m.master), horsP = prevusDe(null);
  // Toujours là quand il y a des Masters : c'est aussi là qu'on lâche un magasin pour le sortir des zones.
  if (hors.length || horsP.length || D.masters.length) {
    // Hors zone : leur CA moyen par mois, et la cible : ce qu'un Master toucherait au taux du réseau s'il les prenait.
    const moyH = hors.reduce((a, m) => a + m.caMoyen, 0), tR = D.reglages.tauxMensuel;
    lignes.push({ groupe: true, hors: true, deposer: deposer(app, D, null), nom: 'Hors zone Master', couleur: '#7a736a', n: hors.length, caMoyen: eur(moyH),
      taux: virg(tR) + ' %', mois: eur(moyH * tR / 100), an: eur(douze(moyH, tR)), bonus: eur(bonusTh(moyH, D.reglages)) });
    for (const m of hors) { lignes.push(ligneMag(app, m, null, cpTxt, D.reglages)); }
    for (const m of horsP) { lignes.push(lignePrevu(app, m, cpTxt, null, D)); }
  }
  Z.lignes = lignes;
  Z.total = { caMoyen: eur(tMoy), mois: eur(tMois), an: eur(tMois * 12), bonus: eur(bonusTh(tMoy, D.reglages)) };
  Z.regle = 'Rémunération : ' + regleRemu(D.reglages);
  Z.cible = hors.length > 0;
  Z.pilote = D.masters.some(x => x.pilote);
  Z.bonusAide = virg(D.reglages.tauxAnnuel) + ' % du CA HT d’un trimestre (3 mois) à ce CA moyen, versé le mois suivant s’il est acquis (scoring et objectif atteints) ; quatre par an';
  Z.form = formMaster(app);
  Z.formMag = formMagasin(app, G, D);
}

/** Ce qu'un CA HT moyen rapporte au Master sur un an : 12 mois du 1 % et les quatre bonus trimestriels (s'ils sont acquis). */
const parAn = (caMoyen, taux, R) => caMoyen * 12 * (taux + R.tauxAnnuel) / 100;
/** Zones & cheptels : « Par an », les 12 mois du 1 % ; « Bonus trimestriel théorique », le 0,5 % d'un trimestre (3 mois)
 *  à ce CA moyen, comme s'il était acquis (scoring et objectif atteints). */
const douze = (caMoyen, taux) => caMoyen * 12 * taux / 100;
const bonusTh = (caMoyen, R) => caMoyen * 3 * R.tauxAnnuel / 100;

const chalTxt = n => n ? n + (n > 1 ? ' codes' : ' code') : 'à dessiner';

/** Le bouton du magasin pilote d'un Master : un clic le désigne, un second le retire. */
function piloter(app, m, nom, x){
  if (!x) { return null; }
  const on = x.pilote === m.id;
  return { pilote: on, piloteAide: on ? nom + ' est le magasin pilote de ' + x.nom + ' : cliquer pour le retirer' : 'Faire de ' + nom + ' le magasin pilote de ' + x.nom,
    piloter: () => envoyer(app, 'PUT', '/masters/' + x.id, { pilote: on ? null : m.id }).then(r => {
      app.setState({ mzMsg: r.ok ? { ok: true, txt: on ? x.nom + ' n’a plus de magasin pilote.' : nom + ' est le magasin pilote de ' + x.nom + '.' } : { ok: false, txt: r.error || 'refusé' } });
      if (r.ok) { charger(app, true); }
    }) };
}

function ligneMag(app, m, x, cpTxt, R){
  // Hors zone : la cible, au taux du réseau (en gris).
  const t = x ? x.taux : R.tauxMensuel, moisM = m.caMoyen * t / 100;
  return { ...piloter(app, m, m.court, x), nom: m.court, cp: cpTxt(m.cp), caMoyen: eur(m.caMoyen), sur: m.moisMoyenne && m.moisMoyenne < 12 ? 'sur ' + m.moisMoyenne + ' mois' : '',
    taux: virg(t) + ' %', mois: eur(moisM), an: eur(douze(m.caMoyen, t)), bonus: eur(bonusTh(m.caMoyen, R)), cible: !x,
    tfb: m.tauxTfb != null ? 'TF Buddy : ' + virg(m.tauxTfb) + ' %' : '', glisser: prendre(m, m.court, x ? x.id : null),
    chalandise: chalTxt(m.chalandise.length), chalVide: !m.chalandise.length,
    dessiner: () => app.setState({ mzEd: { type: 'chalandise', id: m.id, nom: m.court, couleur: '#3A3530', cps: Object.fromEntries(m.chalandise.map(y => [y.cp, y.origine])), outil: 'cercle', km: 8, marge: 0.08, cpMag: m.cp }, mzMsg: null }) };
}

/** Un magasin à ouvrir : sa date d'ouverture prévue et le toggle. Compté, il entre dans la rémunération prévue
 *  du Master, à son CA prévu (vide : la moyenne du réseau) ; la rémunération réelle reste celle des ventes. */
function lignePrevu(app, m, cpTxt, x, D){
  const R = D.reglages, t = x ? x.taux : R.tauxMensuel, ca = m.caPrevuEff || 0;
  const maj = corps => envoyer(app, 'PUT', '/masters/magasins/' + m.id, corps).then(r => {
    if (!r.ok) { app.setState({ mzMsg: { ok: false, txt: r.error || 'refusé' } }); return; }
    charger(app, true);
  });
  return { ...piloter(app, m, m.nom, x), prevu: true, nom: m.nom, cp: cpTxt(m.cp), ouverture: m.ouverture ? 'ouverture prévue ' + moisFr(m.ouverture) : 'à ouvrir',
    glisser: prendre(m, m.nom, x ? x.id : null), compte: !!m.compte, caPrevu: m.caPrevu == null ? '' : String(Math.round(m.caPrevu)), moyenne: String(Math.round(D.caMoyenReseau || 0)),
    taux: virg(t) + ' %', mois: m.compte ? eur(ca * t / 100) : '', an: m.compte ? eur(douze(ca, t)) : '', bonus: m.compte ? eur(bonusTh(ca, R)) : '',
    basculer: e => maj({ compte: !!e.target.checked }),
    poserCa: e => { const v = String(e.target.value || '').replace(/\s/g, '').replace(',', '.'); maj({ caPrevu: v === '' ? null : Number(v) }); },
    chalandise: chalTxt(m.chalandise.length), chalVide: !m.chalandise.length,
    dessiner: () => app.setState({ mzEd: { type: 'chalandise', id: m.id, nom: m.nom, couleur: '#3A3530', cps: Object.fromEntries(m.chalandise.map(y => [y.cp, y.origine])), outil: 'cercle', km: 8, marge: 0.08, cpMag: m.cp }, mzMsg: null }),
    modifier: () => app.setState({ mzMag: { id: m.id, nom: m.nom, cp: m.cp, adresse: m.adresse || '', ouverture: m.ouverture ? m.ouverture.slice(0, 7) : '' }, mzMsg: null, mzForm: null }),
    retirer: () => {
      if (!window.confirm('Retirer ' + m.nom + ' de la carte ?')) { return; }
      envoyer(app, 'POST', '/masters/magasins/' + m.id + '/retirer', {}).then(r => { app.setState({ mzMsg: r.ok ? { ok: true, txt: m.nom + ' est retiré de la carte.' } : { ok: false, txt: r.error } }); if (r.ok) { charger(app, true); } });
    } };
}

function formMaster(app){
  const F = app.state.mzForm;
  if (!F) { return null; }
  const poser = k => e => app.setState({ mzForm: Object.assign({}, app.state.mzForm, { [k]: e.target.value, erreur: null }) });
  return { titre: 'Modifier ' + F.nom, nom: F.nom, email: F.email, region: F.region, couleur: F.couleur || '#8D1D2C', taux: F.taux, erreur: F.erreur || null, envoi: !!F.envoi,
    poserNom: poser('nom'), poserEmail: poser('email'), poserRegion: poser('region'), poserCouleur: poser('couleur'), poserTaux: poser('taux'),
    annuler: () => app.setState({ mzForm: null }),
    enregistrer: () => {
      const f = app.state.mzForm;
      if (f.envoi) { return; }
      const t = String(f.taux || '').trim();
      const corps = { nom: f.nom, email: f.email, region: f.region, couleur: f.couleur || '', taux: t === '' ? null : num(t) };
      app.setState({ mzForm: Object.assign({}, f, { envoi: true, erreur: null }) });
      envoyer(app, 'PUT', '/masters/' + f.id, corps).then(r => {
        if (!r.ok) { app.setState({ mzForm: Object.assign({}, app.state.mzForm, { envoi: false, erreur: r.error || 'refusé' }) }); return; }
        app.setState({ mzForm: null, mzMsg: { ok: true, txt: 'Fiche enregistrée.' } });
        charger(app, true);
      });
    } };
}

/** Le formulaire d'un magasin à ouvrir (hors assistant) : enregistré, sa zone de chalandise se dessine aussitôt. */
function formMagasin(app, G, D){
  const F = app.state.mzMag;
  if (!F) { return null; }
  const poser = k => e => app.setState({ mzMag: Object.assign({}, app.state.mzMag, { [k]: e.target.value, erreur: null }) });
  const cp = String(F.cp || '').trim();
  const x = /^\d{4}$/.test(cp) ? D.masters.find(y => y.cps.some(z => z.cp === cp)) : null;
  return { titre: F.id ? 'Modifier ' + F.nom : 'Ajouter un magasin à ouvrir', nom: F.nom, cp: F.cp, adresse: F.adresse, ouverture: F.ouverture,
    commune: /^\d{4}$/.test(cp) && G ? commune(G, cp) : '', master: /^\d{4}$/.test(cp) ? (x ? 'dans la zone de ' + x.nom : 'hors zone Master') : '',
    erreur: F.erreur || null, envoi: !!F.envoi,
    poserNom: poser('nom'), poserCp: poser('cp'), poserAdresse: poser('adresse'), poserOuverture: poser('ouverture'),
    annuler: () => app.setState({ mzMag: null }),
    enregistrer: () => {
      const f = app.state.mzMag;
      if (f.envoi) { return; }
      app.setState({ mzMag: Object.assign({}, f, { envoi: true, erreur: null }) });
      const corps = { nom: f.nom, cp: String(f.cp || '').trim(), adresse: f.adresse, ouverture: f.ouverture };
      envoyer(app, f.id ? 'PUT' : 'POST', f.id ? '/masters/magasins/' + f.id : '/masters/magasins', corps).then(r => {
        if (!r.ok) { app.setState({ mzMag: Object.assign({}, app.state.mzMag, { envoi: false, erreur: r.error || 'refusé' }) }); return; }
        app.setState({ mzMag: null, mzMsg: { ok: true, txt: f.id ? f.nom + ' est enregistré.' : f.nom + ' est sur la carte : dessinez sa zone de chalandise.' },
          mzEd: f.id ? null : { type: 'chalandise', id: r.id, nom: f.nom, couleur: '#3A3530', cps: {}, outil: 'cercle', km: 8, marge: 0.08, cpMag: corps.cp } });
        charger(app, true);
      });
    } };
}

/** L'éditeur de l'écran : la zone d'un Master (un code postal, un Master) ou la zone de chalandise d'un magasin. */
function valsEdition(app, v, D, G, MS, points, ed){
  const maj = o => app.setState({ mzEd: Object.assign({}, app.state.mzEd, o, o.cps ? { erreur: null } : {}) });
  const master = ed.type === 'master';
  const E = v.edition = editeur(G, ed, maj, { pris: master ? prisPar(D, ed.id) : {}, zones: zonesDe(D, master ? ed.id : null),
    nom: master ? ed.nom : 'chalandise', couleur: ed.couleur, points, cadre: ed.cpMag ? [ed.cpMag] : [] });
  E.titre = master ? 'La zone de ' + ed.nom : 'La zone de chalandise de ' + ed.nom;
  E.master = master;
  if (master) {
    const mags = D.magasins.filter(m => m.cp && ed.cps[m.cp]);
    const x = MS[ed.id];
    const taux = x ? x.taux : D.reglages.tauxMensuel, moy = mags.reduce((a, m) => a + m.caMoyen, 0);
    E.cheptel = { noms: mags.map(m => m.court).concat((D.prevus || []).filter(m => ed.cps[m.cp]).map(m => m.nom + ' (à ouvrir)')).join(', ') || 'aucun magasin',
      caMoyen: eur(moy), mois: eur(moy * taux / 100), taux: virg(taux) + ' %' };
  }
  E.erreur = ed.erreur || null;
  E.envoi = !!ed.envoi;
  E.annuler = () => app.setState({ mzEd: null });
  E.libelle = 'Enregistrer la zone';
  E.enregistrer = () => {
    const o = app.state.mzEd;
    if (o.envoi) { return; }
    maj({ envoi: true });
    const chemin = o.type === 'master' ? '/masters/' + o.id + '/zone' : '/masters/chalandise/' + o.id;
    envoyer(app, 'PUT', chemin, { cps: Object.keys(o.cps).sort().map(cp => ({ cp, origine: o.cps[cp] })) }).then(r => {
      if (!r.ok) { app.setState({ mzEd: Object.assign({}, app.state.mzEd, { envoi: false, erreur: r.error || 'refusé', conflits: r.conflits || app.state.mzEd.conflits }) }); return; }
      app.setState({ mzEd: null, mzMsg: { ok: true, txt: (o.type === 'master' ? 'Zone de ' : 'Zone de chalandise de ') + o.nom + ' enregistrée : ' + r.codes + ' codes postaux.' } });
      charger(app, true);
    });
  };
}

/* --- L'assistant « Ajouter un Master » --------------------------------------------------------------------------------
 * Quatre étapes : le Master ; sa zone (et, à mesure, les magasins qu'elle prend) ; les magasins de la zone et leurs zones
 * de chalandise, avec ceux à ouvrir ; le récapitulatif. Rien n'est écrit avant « Créer le Master » (POST
 * /masters/assistant, une transaction). */

const ETAPES = ['Le Master', 'Sa zone', 'Les magasins', 'Récapitulatif'];
function nouvelAssistant(){
  return { etape: 0, master: { nom: '', email: '', region: '', couleur: '', taux: '' }, cps: {}, outil: 'cercle', km: 10, marge: 0.1, conflits: null,
    chal: {}, nouveaux: [], dessin: null, form: null, erreur: null, envoi: false };
}

function valsAssistant(app, D, G, MS, MG, cpTxt){
  const A = app.state.mzAs;
  const maj = o => app.setState({ mzAs: Object.assign({}, app.state.mzAs, o) });
  const R = D.reglages;
  const M = A.master;
  const couleur = M.couleur || MST_COULEURS[D.masters.length % MST_COULEURS.length];
  const tauxN = String(M.taux || '').trim() === '' ? R.tauxMensuel : (num(M.taux) == null ? R.tauxMensuel : num(M.taux));
  // Les magasins que la zone prend : les ouverts (TF Buddy), ceux à ouvrir déjà connus, ceux ajoutés ici.
  const dansZone = cp => !!(cp && A.cps[cp]);
  const ouverts = D.magasins.filter(m => dansZone(m.cp));
  const connus = (D.prevus || []).filter(m => dansZone(m.cp));
  const nouveaux = A.nouveaux;
  const moy = ouverts.reduce((a, m) => a + m.caMoyen, 0);
  const V = { etapes: ETAPES.map((nom, i) => ({ nom, n: i + 1, on: i === A.etape, fait: i < A.etape, aller: i < A.etape ? () => maj({ etape: i, erreur: null, dessin: null }) : null })),
    etape: A.etape, erreur: A.erreur, envoi: A.envoi, nom: M.nom || 'le nouveau Master',
    annuler: () => { if (window.confirm('Fermer l’assistant ? Rien n’a été enregistré.')) { app.setState({ mzAs: null }); } } };
  const suivant = ok => ok === true ? () => maj({ etape: A.etape + 1, erreur: null, dessin: null }) : () => maj({ erreur: ok });
  V.precedent = A.etape > 0 && !A.dessin ? () => maj({ etape: A.etape - 1, erreur: null }) : null;
  const pris = prisPar(D, null);
  const pointsAs = pointsDe(D, MS).map(p => (dansZone(p.cp) && !(D.masters.some(x => x.cps.some(y => y.cp === p.cp))) ? Object.assign({}, p, { couleur }) : p))
    .concat(nouveaux.filter(n => n.cp).map(n => ({ cp: n.cp, nom: n.nom, couleur, creux: true })));
  const cheptel = { ouverts: ouverts.map(m => ({ nom: m.court, cp: cpTxt(m.cp), statut: 'ouvert', caMoyen: eur(m.caMoyen), mois: eur(m.caMoyen * tauxN / 100) })),
    aOuvrir: connus.map(m => ({ nom: m.nom, cp: cpTxt(m.cp), statut: m.ouverture ? 'à ouvrir · ' + moisFr(m.ouverture) : 'à ouvrir' }))
      .concat(nouveaux.map(n => ({ nom: n.nom, cp: cpTxt(n.cp), statut: n.ouverture ? 'à ouvrir · ' + moisFr(n.ouverture) : 'à ouvrir', nouveau: true }))),
    caMoyen: eur(moy), mois: eur(moy * tauxN / 100), an: eur(parAn(moy, tauxN, R)), taux: virg(tauxN) + ' %', annuel: virg(R.tauxAnnuel) + ' %' };
  V.cheptel = cheptel;

  if (A.etape === 0) {
    const poser = k => e => maj({ master: Object.assign({}, app.state.mzAs.master, { [k]: e.target.value }), erreur: null });
    V.master = { nom: M.nom, email: M.email, region: M.region, couleur, taux: M.taux, tauxReseau: virg(R.tauxMensuel),
      poserNom: poser('nom'), poserEmail: poser('email'), poserRegion: poser('region'), poserCouleur: poser('couleur'), poserTaux: poser('taux') };
    const t = String(M.taux || '').trim();
    V.suivant = suivant(!String(M.nom || '').trim() ? 'Donnez un nom au Master.'
      : (t !== '' && (num(t) == null || num(t) < 0 || num(t) > 10) ? 'Taux propre : de 0 à 10 %, ou vide pour le taux du réseau.' : true));
    return V;
  }
  if (A.etape === 1) {
    V.zone = editeur(G, A, o => maj(o), { pris, zones: zonesDe(D, null), nom: M.nom, couleur, points: pointsAs,
      chalandises: [] });
    V.suivant = suivant(Object.keys(A.cps).length ? true : 'Dessinez la zone : au moins un code postal.');
    return V;
  }
  if (A.etape === 2) {
    // Le dessin d'une zone de chalandise, dans l'assistant.
    if (A.dessin) {
      const d = A.dessin;
      const majD = o => maj({ dessin: Object.assign({}, app.state.mzAs.dessin, o) });
      const E = V.dessin = editeur(G, d, majD, { zones: [{ id: 'mz', nom: M.nom, couleur, cps: Object.keys(A.cps) }], nom: 'chalandise', couleur: '#3A3530',
        points: pointsAs, cadre: d.cpMag ? [d.cpMag] : Object.keys(A.cps) });
      E.titre = 'La zone de chalandise de ' + d.nom;
      E.valider = () => {
        const o = app.state.mzAs, dd = o.dessin;
        if (dd.cle[0] === 'n') {
          const N = o.nouveaux.slice(); N[+dd.cle.slice(1)] = Object.assign({}, N[+dd.cle.slice(1)], { cps: dd.cps });
          maj({ nouveaux: N, dessin: null });
        } else { maj({ chal: Object.assign({}, o.chal, { [dd.cle]: dd.cps }), dessin: null }); }
      };
      E.annuler = () => maj({ dessin: null });
      return V;
    }
    const dessiner = (cle, nom, cp, cps) => () => maj({ dessin: { cle, nom, cpMag: cp, cps: Object.assign({}, cps || {}), outil: 'cercle', km: 8, marge: 0.08, conflits: null } });
    const deja = m => A.chal[m.id] || Object.fromEntries(m.chalandise.map(y => [y.cp, y.origine]));
    V.magasins = ouverts.map(m => { const c = deja(m); return { nom: m.court, cp: cpTxt(m.cp), statut: 'ouvert', chalandise: chalTxt(Object.keys(c).length), chalVide: !Object.keys(c).length,
      modifie: !!A.chal[m.id], dessiner: dessiner(m.id, m.court, m.cp, c) }; })
      .concat(connus.map(m => { const c = deja(m); return { nom: m.nom, cp: cpTxt(m.cp), statut: m.ouverture ? 'à ouvrir · ' + moisFr(m.ouverture) : 'à ouvrir', aOuvrir: true,
        chalandise: chalTxt(Object.keys(c).length), chalVide: !Object.keys(c).length, modifie: !!A.chal[m.id], dessiner: dessiner(m.id, m.nom, m.cp, c) }; }))
      .concat(nouveaux.map((n, i) => ({ nom: n.nom, cp: cpTxt(n.cp), statut: (n.ouverture ? 'à ouvrir · ' + moisFr(n.ouverture) : 'à ouvrir') + ' · nouveau', aOuvrir: true,
        chalandise: chalTxt(Object.keys(n.cps).length), chalVide: !Object.keys(n.cps).length, dessiner: dessiner('n' + i, n.nom, n.cp, n.cps),
        retirer: () => { const N = app.state.mzAs.nouveaux.slice(); N.splice(i, 1); maj({ nouveaux: N }); } })));
    // Ajouter un magasin à ouvrir : son code postal doit être dans la zone (sinon il n'entre pas dans le cheptel).
    const F = A.form;
    V.ouvrirForm = F ? null : () => maj({ form: { nom: '', cp: '', adresse: '', ouverture: '' } });
    if (F) {
      const poser = k => e => maj({ form: Object.assign({}, app.state.mzAs.form, { [k]: e.target.value, erreur: null }) });
      const cp = String(F.cp || '').trim();
      V.form = { nom: F.nom, cp: F.cp, adresse: F.adresse, ouverture: F.ouverture, erreur: F.erreur || null,
        commune: /^\d{4}$/.test(cp) && G ? commune(G, cp) + (dansZone(cp) ? ' · dans la zone' : ' · hors de la zone') : '', horsZone: /^\d{4}$/.test(cp) && !dansZone(cp),
        poserNom: poser('nom'), poserCp: poser('cp'), poserAdresse: poser('adresse'), poserOuverture: poser('ouverture'),
        annuler: () => maj({ form: null }),
        ajouter: () => {
          const f = app.state.mzAs.form, c = String(f.cp || '').trim();
          const err = !String(f.nom || '').trim() ? 'Donnez un nom au magasin.' : (!/^\d{4}$/.test(c) ? 'Code postal : 4 chiffres.'
            : (!app.state.mzAs.cps[c] ? 'Ce code postal n’est pas dans la zone : ajoutez-le à l’étape « Sa zone », ou ajoutez ce magasin plus tard depuis Zones & cheptels.' : null));
          if (err) { maj({ form: Object.assign({}, f, { erreur: err }) }); return; }
          const n = { nom: String(f.nom).trim(), cp: c, adresse: String(f.adresse || '').trim(), ouverture: f.ouverture || '', cps: {} };
          const N = app.state.mzAs.nouveaux.concat([n]);
          // Aussitôt ajouté, sa zone de chalandise se dessine.
          maj({ nouveaux: N, form: null, dessin: { cle: 'n' + (N.length - 1), nom: n.nom, cpMag: c, cps: {}, outil: 'cercle', km: 8, marge: 0.08, conflits: null } });
        } };
    }
    V.suivant = suivant(true);
    return V;
  }
  // Le récapitulatif, puis la création en une fois.
  const sel = Object.keys(A.cps).sort();
  V.recap = { nom: M.nom, email: M.email || '—', region: M.region || '—', couleur, taux: virg(tauxN) + ' %' + (String(M.taux || '').trim() === '' ? ' (taux du réseau)' : ' (taux propre)'),
    codes: sel.length, communes: communesTxt(G, sel, 8),
    chalandises: Object.keys(A.chal).length + nouveaux.filter(n => Object.keys(n.cps).length).length,
    sansChal: ouverts.concat(connus).filter(m => !(A.chal[m.id] ? Object.keys(A.chal[m.id]).length : m.chalandise.length)).map(m => m.court || m.nom)
      .concat(nouveaux.filter(n => !Object.keys(n.cps).length).map(n => n.nom)).join(', '),
    carte: G ? carteSvg(G, { zones: zonesDe(D, null).concat([{ id: 'n', nom: M.nom, couleur, cps: sel, edition: true }]),
      chalandises: ouverts.concat(connus).map(m => ({ cps: Object.keys(A.chal[m.id] || Object.fromEntries(m.chalandise.map(y => [y.cp, 1]))) }))
        .concat(nouveaux.map(n => ({ cps: Object.keys(n.cps) }))), points: pointsAs, cadre: sel, marge: 0.08 }) : null };
  const liste = o => Object.keys(o).sort().map(cp => ({ cp, origine: o[cp] }));
  V.creer = () => {
    const o = app.state.mzAs;
    if (o.envoi) { return; }
    maj({ envoi: true, erreur: null });
    const t = String(o.master.taux || '').trim();
    const corps = { master: { nom: o.master.nom, email: o.master.email, region: o.master.region, couleur: o.master.couleur || couleur, taux: t === '' ? null : num(t) },
      cps: liste(o.cps), chalandises: Object.fromEntries(Object.entries(o.chal).map(([k, c]) => [k, liste(c)])),
      nouveaux: o.nouveaux.map(n => ({ nom: n.nom, cp: n.cp, adresse: n.adresse, ouverture: n.ouverture, cps: liste(n.cps) })) };
    envoyer(app, 'POST', '/masters/assistant', corps).then(r => {
      if (!r.ok) {
        const conf = r.conflits ? { etape: 1, conflits: r.conflits } : {};
        maj(Object.assign({ envoi: false, erreur: r.error || 'refusé' }, conf));
        return;
      }
      const url = location.origin + '/masterzone/?m=' + r.id + '&jeton=' + r.jeton;
      app.setState({ mzAs: null, mzMsg: { ok: true, txt: o.master.nom + ' est créé avec ' + sel.length + ' codes postaux. Son lien personnel : ', lien: url } });
      charger(app, true);
    });
  };
  return V;
}

/* --- Vue du Master : sa page /masterzone/, le Master choisi dans la liste ------------------------------------------- */

function valsVue(app, v, D, G, MS){
  const S = app.state;
  const id = S.mzVue && MS[S.mzVue] ? S.mzVue : (D.masters[0] ? D.masters[0].id : null);
  const V = v.vue = { vide: id == null };
  if (id == null) { return; }
  const x = MS[id];
  const url = location.origin + '/masterzone/?m=' + x.id + '&jeton=' + x.jeton + (D.mois ? '&mois=' + D.mois : '');
  V.options = D.masters.map(m => ({ val: String(m.id), nom: m.nom + (m.region ? ' · ' + m.region : ''), on: m.id === id }));
  V.choisir = e => app.setState({ mzVue: +e.target.value });
  V.couleur = x.couleur;
  V.url = url;
  V.copier = () => {
    const fini = ok => app.setState({ mzMsg: { ok: true, txt: (ok ? 'Lien copié' : 'Lien') + ' pour ' + x.nom + ' : ', lien: url.replace(/&mois=.*$/, '') } });
    if (navigator.clipboard) { navigator.clipboard.writeText(url.replace(/&mois=.*$/, '')).then(() => fini(true), () => fini(false)); } else { fini(false); }
  };
  V.html = pageMaster(vueMaster(D, id), G);
}

/* --- Rémunération ---------------------------------------------------------------------------------------------------- */

function valsRemu(app, v, D, MS, MG, R){
  const S = app.state;
  const Rm = v.remu = { regles: reglesTxt(R), regle: regleRemu(R), mois: moisNom(D.mois), seuil: R.seuilScoring,
    an: (D.moisAn || []).length ? moisNom(D.moisAn[0]).split(' ')[0] + ' – ' + moisNom(D.mois) : moisNom(D.mois),
    annuelTaux: virg(R.tauxAnnuel) + ' %', criteres: CLES.map(k => CRIT[k]), selonScoring: !!R.mensuelSelonScoring,
    taux: virg(R.tauxMensuel) + ' %', bonus: bonusInfo(R, D.mois), conditions: conditionsBonus(R),
    // Le % du bonus trimestriel se change sur place, dans le titre du bloc (le même réglage que Réglages › Bonus trimestriel).
    annuelValeur: virg(R.tauxAnnuel),
    poserAnnuel: e => {
      const v = Number(String(e.target.value || '').replace(/\s/g, '').replace(',', '.'));
      if (String(e.target.value).trim() === '' || !isFinite(v)) { e.target.value = virg(R.tauxAnnuel); return; }
      if (v === R.tauxAnnuel) { return; }
      const n = JSON.parse(JSON.stringify(D.reglages)); n.tauxAnnuel = v;
      envoyer(app, 'PUT', '/masters/reglages', { reglages: n }).then(res => {
        app.setState({ mzMsg: res.ok ? { ok: true, txt: 'Bonus trimestriel : ' + virg(v) + ' % du CA HT du trimestre. La rémunération est recalculée.' } : { ok: false, txt: res.error || 'refusé' } });
        if (res.ok) { charger(app, true); }
      });
    } };
  const score = [], remu = [];
  const t = { ca: 0, mens: 0, max: 0, caAn: 0, enJeu: 0, acquis: 0 };
  for (const x of D.masters) {
    score.push({ groupe: true, couleur: x.couleur, nom: x.nom, region: x.region, score: scoreTxt(x.score), cls: scoreCls(x.score, R), pct: x.score });
    remu.push({ groupe: true, couleur: x.couleur, nom: x.nom, region: x.region, taux: virg(x.taux) + ' %' + (x.tauxPropre ? ' (taux propre)' : ''),
      mensuel: eur(x.mensuel), max: R.mensuelSelonScoring ? 'sur ' + eur(x.mensuelMax) : '', acquis: eur(x.annuelAcquis), enJeu: eur(x.annuelEnJeu),
      acquisCls: x.annuelAcquis > 0 ? 'ok' : 'mu' });
    t.mens += x.mensuel; t.max += x.mensuelMax; t.enJeu += x.annuelEnJeu; t.acquis += x.annuelAcquis;
    for (const id of x.magasins) {
      const m = MG[id], A = m.annuel, an = annuelTxt(m, R);
      t.ca += m.caHt || 0; t.caAn += A.caHt || 0;
      score.push({ nom: m.court, crit: CLES.map(k => caseCrit(m, k)), score: scoreTxt(m.score), cls: scoreCls(m.score, R),
        scoreAn: scoreTxt(A.scoring), clsAn: scoreCls(A.scoring, R), pct: m.score, pctAn: A.scoring });
      remu.push({ nom: m.court, ca: eur(m.caHt), mensuel: m.repris ? '0 € (repris par le siège)' : eur(m.mensuel), max: R.mensuelSelonScoring && !m.repris ? 'sur ' + eur(m.mensuelMax) : '',
        mensCls: m.repris ? 'ko' : '', mensAide: m.repris ? reprisTxt(m, D.role) + ' : son ' + virg(x.taux) + ' % du mois revient au siège.' : '',
        score: scoreTxt(m.score), scoreCls: scoreCls(m.score, R), scorePct: m.score, scoringPct: A.scoring, objectifN: A.objectifPct,
        caAn: eur(A.caHt), scoring: scoreTxt(A.scoring), scoringCls: A.scoring == null ? 'mu' : (A.scoringOk ? 'ok' : 'ko'),
        objectif: A.objectifPct == null ? 'pas de budget' : A.objectifPct + ' %', objectifCls: A.objectifPct == null ? 'mu' : (A.objectifOk ? 'ok' : 'ko'),
        annuel: eur(an.montant), etat: an.etat, annuelCls: an.cls });
    }
  }
  Rm.score = score; Rm.remu = remu;
  Rm.total = { ca: eur(t.ca), mensuel: eur(t.mens), max: R.mensuelSelonScoring ? 'sur ' + eur(t.max) : '', caAn: eur(t.caAn), acquis: eur(t.acquis), enJeu: eur(t.enJeu) };
  Rm.vide = !D.masters.length;
  Rm.seuilObjectif = R.seuilObjectif;
  Rm.aide = { score: reglesTxt(R) + '. ' + (R.sansMesure === 'zero' ? 'Sans mesure : 0 point.' : 'Sans mesure : le critère ne compte pas.'),
    bonus: 'Acquis si ' + conditionsBonus(R) + (Rm.bonus.definitif ? '.' : ' ; le montant versé est celui du dernier mois du trimestre.') };
  Rm.horsZone = D.magasins.filter(m => !m.master).map(m => m.court).join(', ');
  Rm.sansMesure = R.sansMesure === 'zero' ? 'Sans mesure, un critère vaut 0 point.' : 'Sans mesure (pas de budget, pas de visite depuis 3 mois…), le critère ne compte pas : le score se calcule sur les autres.';
  Rm.couverture = D.tachesJours && D.tachesJours.total ? (D.tachesJours.releves < D.tachesJours.total ? 'Tâches relevées sur ' + D.tachesJours.releves + ' jours du mois sur ' + D.tachesJours.total + '.' : '') : '';
  // Ce que la marque demande : toutes les tâches du mois, magasin par magasin, et leur note.
  Rm.demandes = D.magasins.slice().sort((a, b) => (a.taches.note == null) - (b.taches.note == null) || (a.taches.note || 0) - (b.taches.note || 0)).map(m => {
    const c = caseCrit(m, 'taches');
    return { nom: m.court, master: m.master ? MS[m.master].nom : 'hors zone', couleur: m.master ? MS[m.master].couleur : '#7a736a',
      attendues: m.taches.attendues || '—', faites: m.taches.attendues ? m.taches.faites : '—', pasFaites: m.taches.pasFaites || 0,
      note: c.txt === 'pas de note' ? 'pas de note' : c.txt + ' / 5', cls: m.taches.note == null ? 'mu' : c.cls, notePct: m.taches.note == null ? null : m.taches.note * 20,
      manquees: m.taches.manquees.slice(0, 3).map(([n, k]) => n + ' × ' + k).join(' · ') || (m.taches.attendues && !m.taches.pasFaites ? 'tout est fait' : '') };
  });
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
  const champ = k => e => maj(n => { n[k] = e.target.value; });
  return {
    tauxMensuel: virg(r.tauxMensuel), tauxAnnuel: virg(r.tauxAnnuel), seuilScoring: virg(r.seuilScoring), seuilObjectif: virg(r.seuilObjectif),
    selonScoring: r.mensuelSelonScoring ? '1' : '0',
    sansMesure: r.sansMesure, multiple: virg(r.multiple), prime: virg(r.primePourMille), versee: r.primeVersee,
    poserTauxMensuel: champ('tauxMensuel'), poserTauxAnnuel: champ('tauxAnnuel'), poserSeuilScoring: champ('seuilScoring'), poserSeuilObjectif: champ('seuilObjectif'),
    poserSelon: e => maj(n => { n.mensuelSelonScoring = e.target.value === '1'; }), poserSansMesure: champ('sansMesure'),
    poserMultiple: champ('multiple'), poserPrime: champ('primePourMille'), poserVersee: champ('primeVersee'),
    somme, sommeOk: somme === 100,
    criteres: r.criteres.map((c, i) => ({ k: c.k, nom: CRIT[c.k], poids: c.poids, unite: c.k === 'objectif' ? ' %' : (c.k === 'visites' ? ' / 100' : ' / 5'), dernier: c.paliers.length ? virg(c.paliers[c.paliers.length - 1][0]) : '',
      poserPoids: e => maj(n => { n.criteres[i].poids = e.target.value; }),
      paliers: c.paliers.map((p, j) => ({ seuil: virg(p[0]), part: p[1], id: c.k + '-' + j,
        poserSeuil: e => maj(n => { n.criteres[i].paliers[j][0] = e.target.value; }),
        poserPart: e => maj(n => { n.criteres[i].paliers[j][1] = e.target.value; }),
        retirer: c.paliers.length > 1 ? () => maj(n => { n.criteres[i].paliers.splice(j, 1); }) : null })),
      ajouter: c.paliers.length < 6 ? () => maj(n => {
        const P = n.criteres[i].paliers, d = P[P.length - 1] || [100, 100];
        const pas = c.k === 'google' || c.k === 'taches' ? 0.2 : (c.k === 'visites' ? 10 : 5);
        P.push([Math.max(0, Math.round(((num(d[0]) || 0) - pas) * 10) / 10), Math.max(0, (num(d[1]) || 0) - 10)]);
      }) : null })),
    erreur: Rg.erreur || null, envoi: !!Rg.envoi,
    annuler: () => app.setState({ mzReg: null }),
    defaut: () => readOne('/masters/reglages').then(d => { if (d && d.defaut) { app.setState({ mzReg: { r: d.defaut } }); } }),
    enregistrer: () => {
      const g = app.state.mzReg;
      if (g.envoi) { return; }
      const n = JSON.parse(JSON.stringify(g.r));
      ['tauxMensuel', 'tauxAnnuel', 'seuilScoring', 'seuilObjectif', 'multiple', 'primePourMille'].forEach(k => { n[k] = num(n[k]); });
      n.criteres.forEach(c => { c.poids = num(c.poids); c.paliers = c.paliers.map(p => [num(p[0]), num(p[1])]); });
      app.setState({ mzReg: Object.assign({}, g, { envoi: true, erreur: null }) });
      envoyer(app, 'PUT', '/masters/reglages', { reglages: n }).then(res => {
        if (!res.ok) { app.setState({ mzReg: Object.assign({}, app.state.mzReg, { envoi: false, erreur: res.error || 'refusé' }) }); return; }
        app.setState({ mzReg: null, mzMsg: { ok: true, txt: 'Réglages enregistrés : la rémunération est recalculée.' } });
        charger(app, true);
      });
    } };
}

/* --- Le rôle du Master (04/12/2026) ---------------------------------------------------------------------------------- */

/** Ce qui qualifie un Master, ses responsabilités, ce qu'il touche ; les variables se changent dans le texte. */
function valsRole(app, c){
  const S = app.state, L = S.mzRoleL;
  if (!L) {
    app.setState({ mzRoleL: { chargement: true } });
    readOne('/masters/role').then(d => app.setState({ mzRoleL: { d: d && d.role ? d : { error: d && d.error ? d.error : 'injoignable' } } }));
  }
  const d = L && L.d;
  const V = c.mst = { ecran: 'role', chargement: !d,
    erreur: d && d.error ? (d.error === 'injoignable' ? 'Le serveur du cockpit n’a pas répondu : réessayez dans un instant.' : d.error) : null };
  if (!d || d.error) { return; }
  const role = d.role;
  V.msg = S.mzMsg || null;
  V.fermerMsg = () => app.setState({ mzMsg: null });
  V.relire = () => app.setState({ mzRoleL: null });
  const poser = k => e => {
    const n = Object.assign({}, app.state.mzRoleL.d.role, { [k]: parseInt(String(e.target.value).replace(/[^\d]/g, ''), 10) });
    if (isNaN(n[k]) || n[k] === role[k]) { e.target.value = role[k]; return; }
    envoyer(app, 'PUT', '/masters/role', { role: n }).then(res => {
      if (!res.ok) { app.setState({ mzMsg: { ok: false, txt: 'Pas enregistré : ' + (res.error || 'refusé') } }); return; }
      const g = app.state.mzRoleL;
      // La reprise par la marque change la rémunération : Zones, Rémunération et Vue du Master se relisent.
      app.setState({ mzRoleL: { d: Object.assign({}, g.d, { role: res.role || n }) }, mzL: null, mzMsg: { ok: true, txt: 'Enregistré.' } });
    });
  };
  V.role = {
    blocs: roleContenu(d.reglages).map(b => ({ titre: b.titre, pied: b.pied || '',
      items: b.items.map(i => i.map(p => typeof p === 'string' ? { txt: p } : { v: p.v, val: role[p.v] >= 10000 ? nf(role[p.v], 0) : String(role[p.v]), unite: p.unite || '', poser: poser(p.v) })) })),
    pdf: () => { if (!rolePdf(role, d.reglages)) { app.setState({ mzMsg: { ok: false, txt: 'Fenêtre bloquée par le navigateur : autorisez les fenêtres pour le cockpit.' } }); } },
  };
}
