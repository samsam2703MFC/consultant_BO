/* Cockpit CEO — Produits › Catégories et sections (29/11/2026, maquette consultant/docs/maquettes/categories-sections).
 * Sam : « phase 2 : fais un formulaire de travail avec les API vers TF Buddy ». Chaque catégorie de la marque reçoit sa zone
 * de production (sa section) ; les catégories sans zone d'abord, triées par leurs ventes des 8 dernières semaines dans tout
 * le réseau. « Enregistrer dans TF Buddy » écrit chaque changement (PATCH /product-categories/{id}), relit, et ne compte que
 * ce qui est constaté. Serveur : consultant/src/categories_sections.php. Gabarit : categories-sections-tpl.js. */
import { readOne, write } from './api.js';

const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d }).replace(/[  ]/g, ' ');
const eur = v => nf(v, 0) + ' €';
const pc = v => nf(v, 1) + ' %';
const dateFr = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) : '';

function charger(app, frais){
  const L = app.state.csL;
  if (!frais && L && (L.d || L.chargement)) { return; }
  app.setState({ csL: { chargement: true, d: L ? L.d : null } });
  readOne('/produits/categories-sections' + (frais ? '?rafraichir=1' : '')).then(d => app.setState({ csL: { chargement: false, d: d || { error: 'injoignable' } } }));
}

function envoyer(app, admin){
  const L = Object.entries(app.state.csCh || {}).map(([id, zone]) => ({ id: Number(id), zone }));
  if (!L.length || app.state.csEnvoi) { return; }
  app.setState({ csEnvoi: true, csRes: null });
  write(app.source || 'api', 'POST', '/produits/categories-sections', Object.assign(admin ? { compte: 'admin' } : {}, { changements: L })).then(r => {
    // `ok` de write() dit le statut HTTP ; ce qui compte, c'est chaque catégorie relue.
    const res = r && Array.isArray(r.resultats) ? { resultats: r.resultats } : { error: (r && r.error) || 'Le serveur du cockpit n’a pas répondu : rien n’est compté.' };
    const restants = {};
    (res.resultats || []).forEach(x => { if (!x.ok) { restants[x.id] = x.voulu; } });
    app.setState({ csEnvoi: false, csRes: res, csCh: res.resultats ? restants : app.state.csCh });
    if ((res.resultats || []).some(x => x.ok)) { charger(app, true); }
  });
}

export function valsCatSections(app, c){
  const S = app.state;
  charger(app, false);
  const LL = S.csL || {};
  const D = LL.d && !LL.d.error ? LL.d : null;
  const v = { chargement: !!LL.chargement && !D, erreur: LL.d && LL.d.error ? (LL.d.error === 'injoignable' ? 'Le serveur du cockpit ou TF Buddy n’a pas répondu : réessayez dans un instant.' : LL.d.error) : null };
  c.cs = v;
  if (!D) { return; }
  const ch = S.csCh || {}, zones = D.zones || [], tous = D.categories || [];
  const sans = tous.filter(k => k.zone == null && k.ca > 0);
  const filtre = S.csF || 'sans', q = String(S.csQ || '').trim().toLowerCase();
  const liste = (filtre === 'sans' ? sans : tous).filter(k => !q || k.nom.toLowerCase().indexOf(q) >= 0 || String(k.groupe || '').toLowerCase().indexOf(q) >= 0);
  const gain = tous.reduce((a, k) => a + (ch[k.id] != null && k.zone == null ? k.ca : 0), 0);
  const cov2 = D.total ? Math.round((D.avecZone + gain) / D.total * 1000) / 10 : D.couverture;
  v.band = { cov: pc(D.couverture), covN: D.couverture, plusN: Math.max(0, cov2 - D.couverture), total: eur(D.total), nSans: sans.length, caSans: eur(sans.reduce((a, k) => a + k.ca, 0)),
    periode: 'du ' + dateFr((D.periode || {}).du) + ' au ' + dateFr((D.periode || {}).au) + ', ' + (D.magasins || 0) + ' magasins',
    relire: LL.chargement ? null : () => { app.setState({ csRes: null }); charger(app, true); }, relecture: !!LL.chargement };
  v.filtres = [['sans', 'Sans zone', sans.length], ['toutes', 'Toutes', tous.length]].map(([k, nom, n]) => ({ nom, n, on: filtre === k, choisir: () => app.setState({ csF: k }) }));
  v.q = S.csQ || '';
  v.poserQ = e => app.setState({ csQ: e.target.value });
  const R = S.csRes, rp = {};
  ((R && R.resultats) || []).forEach(x => { rp[x.id] = x; });
  v.lignes = liste.map(k => {
    const cur = ch[k.id] != null ? ch[k.id] : k.zone, r = rp[k.id], mod = ch[k.id] != null;
    return { nom: k.nom, groupe: k.groupe || '', ambigu: k.ambigu, inactif: !k.actif, produits: k.produits, ca: k.ca ? eur(k.ca) : '—', part: k.ca ? pc(k.part) : '—', mod,
      options: [{ id: '', nom: '— à choisir —', on: cur == null }].concat(zones.map(z => ({ id: String(z.id), nom: z.nom, on: z.id === cur }))),
      poser: e => {
        const val = e.target.value === '' ? null : Number(e.target.value), n = Object.assign({}, app.state.csCh || {});
        if (val == null || val === k.zone) { delete n[k.id]; } else { n[k.id] = val; }
        app.setState({ csCh: n, csRes: null });
      },
      etat: r ? (r.ok ? 'ok' : 'ko') : (mod ? 'mod' : ''), etatTxt: r ? (r.ok ? 'écrite' : 'refusée') : (mod ? 'modifiée' : ''),
      etatTitre: r && !r.ok ? (r.erreur || '') + (r.reponse ? ' — réponse de TF Buddy : ' + JSON.stringify(r.reponse).slice(0, 300) : '') : '' };
  });
  const nCh = Object.keys(ch).length;
  const res = R && R.resultats ? { ok: R.resultats.filter(x => x.ok).length, ko: R.resultats.filter(x => !x.ok).length, refus: R.resultats.some(x => !x.ok && (x.code === 401 || x.code === 403)) } : null;
  v.pied = nCh || R ? {
    txt: nCh ? `<b>${nCh} changement${nCh > 1 ? 's' : ''}</b> · ${eur(gain)} rattachés · ${pc(D.couverture)} → <b>${pc(cov2)}</b>` : '',
    res: res ? `${res.ok} écrite${res.ok > 1 ? 's' : ''} dans TF Buddy${res.ko ? ` · <b class="ko">${res.ko} refusée${res.ko > 1 ? 's' : ''}</b> (le détail au survol)` : ''}` : (R && R.error ? `<b class="ko">${R.error}</b>` : ''),
    annuler: nCh && !S.csEnvoi ? () => app.setState({ csCh: {}, csRes: null }) : null,
    enregistrer: nCh && !S.csEnvoi ? () => envoyer(app, false) : null,
    admin: res && res.refus && nCh && !S.csEnvoi ? () => envoyer(app, true) : null,
    envoi: !!S.csEnvoi
  } : null;
}
