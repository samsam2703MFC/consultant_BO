/* Cockpit CEO — Vérification › Frais fixes (05/12/2026, maquette consultant/docs/maquettes/frais-fixes, v3).
 * Sam : « un poste où je vérifie (et corrige) les frais fixes de chaque magasin » ; « la marque donne la structure et [les
 * franchisés] doivent remplir » ; « ce qui est hors structure, je l'efface à la main ». Trois vues, par onglets :
 *   Structure   les groupes (repère en % du CA hors TVA) et les postes (type de TF Buddy, retenu ou non, TVA) ; le brouillon
 *               se reprend de Halle puis de Sombreffe, se garde, se publie aux magasins ;
 *   Réseau      la structure de chaque magasin pour le mois, hors TVA, face au repère ;
 *   un magasin  ses postes (le montant se corrige : il s'écrit dans TF Buddy), ses lignes hors structure (rattacher,
 *               effacer), « Marquer vérifié ».
 * Standardiser (Sam, 05/12/2026) : un poste « cumule aussi » des libellés (proposés à la reprise, rangés à la main, ou
 * « toujours » depuis une ligne hors structure) ; « Réécrire les lignes dans TF Buddy » donne à chaque ligne le nom et le
 * type de son poste, magasin par magasin et mois par mois.
 * Tout se relit après chaque écriture ; une écriture sans réponse de TF Buddy est dite, jamais rejouée.
 * Serveur : consultant/src/frais_fixes.php. Gabarit : frais-fixes-tpl.js. Style : frais-fixes.css (frf-). */
import { readOne, write } from './api.js';

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d }).replace(/[  ]/g, ' ');
const eur = v => v == null ? '—' : nf(v, 2) + ' €';
const eur0 = v => v == null ? '—' : nf(v, 0) + ' €';
const pc = v => v == null ? '—' : nf(v, 1) + ' %';
const rep = v => v == null ? '' : nf(v, Number.isInteger(v) ? 0 : 1);
const moisLib = ym => MOIS[+ym.slice(5, 7) - 1] + ' ' + ym.slice(0, 4);
const jour = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) : '';
const tvaTxt = p => p.tva ? nf(p.taux, Number.isInteger(p.taux) ? 0 : 1) + ' % comprise' : 'sans TVA';
const pl = (n, mot) => n + ' ' + mot + (n > 1 ? 's' : '');

/** Un montant tapé, à la belge (« 1.234,56 », « 1234,56 », « 1 234 ») : le nombre ; vide : null ; illisible : NaN. */
function montantLu(v){
  let t = String(v == null ? '' : v).replace(/[\s   €]/g, '');
  if (t === '') { return null; }
  if (t.indexOf(',') >= 0) { if (!/^\d{1,3}(\.\d{3})*,\d*$|^\d+,\d*$/.test(t)) { return NaN; } t = t.replace(/\./g, '').replace(',', '.'); }
  else if (/^[1-9]\d{0,2}(\.\d{3})+$/.test(t)) { t = t.replace(/\./g, ''); }
  return /^(\d+\.?\d*|\.\d+)$/.test(t) ? Math.round(parseFloat(t) * 100) / 100 : NaN;
}

function charger(app, force){
  const S = app.state, L = S.ffL, mois = S.ffMois || '';
  if (!force && L && (L.chargement || (L.d && L.mois === mois))) { return; }
  app.setState({ ffL: { chargement: true, d: L ? L.d : null, mois } });
  readOne('/frais-fixes' + (mois ? '?mois=' + mois : '')).then(d => app.setState({ ffL: { chargement: false, d: d || { error: 'injoignable' }, mois } }));
}

/** Une écriture : une seule à la fois ; son message, puis tout se relit (aussi après un refus qui demande de relire). */
function envoyer(app, cle, methode, chemin, corps, fin){
  if (app.state.ffEnvoi) { return; }
  app.setState({ ffEnvoi: cle, ffMsg: null, ffConf: null });
  write(app.source || 'api', methode, chemin, corps).then(r => {
    const ok = !!(r && r.ok);
    app.setState({ ffEnvoi: null, ffMsg: ok ? (r.texte ? { cls: 'ok', txt: r.texte } : null) : { cls: 'ko', txt: (r && r.error) || 'Le serveur du cockpit n’a pas répondu : rien n’est compté.' } });
    if (fin) { fin(r, ok); }
    if (ok || (r && r.relire)) { charger(app, true); }
  });
}

/** Les mois de l'écran : celui en cours et les douze d'avant. */
function moisEcran(){
  const opts = [], t = new Date();
  for (let i = 0; i <= 12; i++) { const d = new Date(t.getFullYear(), t.getMonth() - i, 1); opts.push(d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0')); }
  return opts;
}

/**
 * Réécrire les lignes dans TF Buddy : un appel par magasin et par mois (le serveur relit le mois, réécrit, dit ce qu'il
 * reste), l'un après l'autre ; le premier refus arrête tout et se dit, avec ce qui est déjà fait. Rien n'est rejoué.
 */
function reecrire(app, cibles){
  if (app.state.ffEnvoi) { return; }
  let fait = 0, i = 0, tours = 0;
  const finir = msg => { app.setState({ ffEnvoi: null, ffStd: null, ffMsg: msg }); charger(app, true); };
  const suite = () => {
    if (i >= cibles.length) {
      finir({ cls: 'ok', txt: fait ? pl(fait, 'ligne') + ' réécrite' + (fait > 1 ? 's' : '') + ' dans TF Buddy, au nom et au type de leur poste.' : 'Rien à réécrire : chaque ligne porte déjà le nom et le type de son poste.' });
      return;
    }
    const c = cibles[i];
    app.setState({ ffEnvoi: 'reecrire', ffConf: null, ffMsg: null, ffStd: c.nom + ', ' + moisLib(c.mois) });
    write(app.source || 'api', 'POST', '/frais-fixes/reecrire', { shop: c.shop, mois: c.mois }).then(r => {
      if (!(r && r.ok)) {
        fait += (r && r.reecrites) || 0;
        finir({ cls: 'ko', txt: ((r && r.error) || 'Le serveur du cockpit n’a pas répondu pour ' + c.nom + ', ' + moisLib(c.mois) + '.') + (fait ? ' En tout, ' + pl(fait, 'ligne') + ' réécrite' + (fait > 1 ? 's' : '') + '.' : '') + ' La réécriture s’arrête là.' });
        return;
      }
      fait += r.reecrites || 0;
      if (r.reste > 0 && r.reecrites > 0 && ++tours < 30) { suite(); return; }   // le même mois, la suite de ses lignes
      i++; tours = 0; suite();
    });
  };
  suite();
}

/* --- la structure ------------------------------------------------------------------------------------------------- */

function valsStructure(app, D, v){
  const S = app.state, St = D.structure, E = S.ffS || St.edition, occupe = !!S.ffEnvoi;
  const modifier = fn => { const N = JSON.parse(JSON.stringify(E)); fn(N); app.setState({ ffS: N, ffMsg: null }); };
  const idNeuf = (pfx, pris) => { let id; do { id = pfx + Math.random().toString(36).slice(2, 9); } while (pris.indexOf(id) >= 0); return id; };
  const types = D.types || [];
  const poste = p => {
    const sur = fn => modifier(N => { const x = N.postes.find(y => y.id === p.id); if (x) { fn(x, N); } });
    return { id: p.id, nom: p.nom, retenu: !!p.retenu, tva: !!p.tva, vu: (p.vu || []).join(', '),
      // Ce que le poste cumule : « retirer » rend le libellé aux « pas retenus ».
      aussi: (p.aussi || []).map(a => ({ nom: a.nom, vu: (a.vu || []).join(', '),
        retirer: () => modifier(N => {
          const x = N.postes.find(y => y.id === p.id); if (!x) { return; }
          x.aussi = (x.aussi || []).filter(y => y.nom !== a.nom);
          N.postes.push({ id: idNeuf('p', N.postes.map(y => y.id)), groupe: x.groupe, nom: a.nom, type: null, tva: !!x.tva, taux: x.taux, retenu: false, vu: a.vu || [], anciens: [], aussi: [] });
        }) })),
      // Un libellé pas retenu se range dans un poste retenu : il disparaît de la liste et compte dans ce poste.
      cibles: p.retenu || !String(p.nom || '').trim() ? null : E.postes.filter(y => y.retenu && String(y.nom || '').trim()).map(y => ({ id: y.id, nom: y.nom })),
      cumulerDans: e => { const cible = e.target.value; if (!cible) { return; } modifier(N => {
        const x = N.postes.find(y => y.id === cible), moi = N.postes.find(y => y.id === p.id); if (!x || !moi) { return; }
        x.aussi = (x.aussi || []).concat([{ nom: moi.nom, vu: moi.vu || [] }], moi.aussi || []);
        N.postes = N.postes.filter(y => y.id !== p.id);
      }); },
      groupes: (p.groupe ? [] : [{ id: '', nom: '— groupe —', on: true }]).concat(E.groupes.map(g => ({ id: g.id, nom: g.nom, on: g.id === p.groupe }))),
      taux: (D.taux || [0, 6, 12, 21]).map(t => ({ nom: nf(t, 0) + ' %', on: (p.tva ? +p.taux : 0) === +t, choisir: () => sur(x => { x.taux = +t; x.tva = +t > 0; }) })),
      poserNom: e => sur(x => { x.nom = e.target.value; }),
      poserGroupe: e => sur(x => { x.groupe = e.target.value || null; }),
      retenir: () => sur((x, N) => { x.retenu = true; if (!x.groupe && N.groupes.length) { x.groupe = N.groupes[0].id; } }),
      ecarter: () => sur(x => { x.retenu = false; }),
      tvaOui: () => sur(x => { x.tva = true; x.taux = +x.taux > 0 ? +x.taux : 21; }),
      tvaNon: () => sur(x => { x.tva = false; x.taux = 0; }),
      retirer: p.retenu ? null : () => modifier(N => { N.postes = N.postes.filter(y => y.id !== p.id); }) };
  };
  const retenus = E.postes.filter(p => p.retenu), ecartes = E.postes.filter(p => !p.retenu);
  // Ce que publier fera dans TF Buddy (le serveur tranche, sur la liste relue) : un poste dont un type porte déjà le nom
  // le reprend ; un poste renommé renomme le type qu'il tenait ; les autres créent le leur.
  const cle = t => String(t == null ? '' : t).trim().replace(/\s+/g, ' ').toLowerCase();
  const parNom = {}, parId = {}; types.forEach(t => { if (!(cle(t.nom) in parNom)) { parNom[cle(t.nom)] = String(t.id); } parId[String(t.id)] = t.nom; });
  const tenus = St.tenus || {}, pris = {}, aCreer = [], aRenommer = [];
  retenus.forEach(p => { if (cle(p.nom) in parNom) { pris[parNom[cle(p.nom)]] = true; } });
  retenus.forEach(p => {
    if (!p.nom.trim() || cle(p.nom) in parNom) { return; }
    const t = tenus[p.id] == null ? null : String(tenus[p.id]);
    if (t && parId[t] != null && !pris[t]) { pris[t] = true; aRenommer.push(parId[t] + ' → ' + p.nom.trim()); } else { aCreer.push(p.nom.trim()); }
  });
  const dansTfb = (aCreer.length ? ' Dans TF Buddy, ' + pl(aCreer.length, 'type') + ' de frais ' + (aCreer.length > 1 ? 'seront créés' : 'sera créé') + ' : ' + aCreer.map(n => '« ' + n + ' »').join(', ') + '.' : '')
    + (aRenommer.length ? ' ' + (aRenommer.length > 1 ? 'Types renommés' : 'Type renommé') + ' dans TF Buddy : ' + aRenommer.join(', ') + '.' : '');
  const modifiee = !!S.ffS;
  v.structure = {
    groupes: E.groupes.map(g => {
      const L = retenus.filter(p => p.groupe === g.id);
      return { id: g.id, nom: g.nom, repere: rep(g.repere), postes: L.map(poste),
        poserNom: e => modifier(N => { N.groupes.find(y => y.id === g.id).nom = e.target.value; }),
        poserRepere: e => { const m = montantLu(e.target.value); if (Number.isNaN(m) || (m != null && m > 100)) { app.setState({ ffMsg: { cls: 'ko', txt: 'Le repère : un pourcentage, de 0 à 100.' } }); return; } modifier(N => { N.groupes.find(y => y.id === g.id).repere = m; }); },
        ajouter: () => modifier(N => { N.postes.push({ id: idNeuf('p', N.postes.map(y => y.id)), groupe: g.id, nom: '', type: null, tva: true, taux: 21, retenu: true, vu: [], anciens: [], aussi: [] }); }),
        retirer: L.length || E.postes.some(p => p.groupe === g.id) ? null : () => modifier(N => { N.groupes = N.groupes.filter(y => y.id !== g.id); }) };
    }),
    ecartes: ecartes.map(poste),
    ajouterGroupe: () => modifier(N => { N.groupes.push({ id: idNeuf('g', N.groupes.map(y => y.id)), nom: 'Nouveau groupe', repere: null }); }),
    compte: pl(retenus.length, 'poste') + ' dans la structure' + (ecartes.length ? ', ' + ecartes.length + ' pas retenu' + (ecartes.length > 1 ? 's' : '') : '') + '.',
    tfb: aCreer.length ? pl(aCreer.length, 'poste') + ' sans type de frais dans TF Buddy : ' + (aCreer.length > 1 ? 'ils seront créés' : 'il sera créé') + ' à la publication.' : (retenus.length ? 'Chaque poste a son type de frais dans TF Buddy.' : ''),
    etat: !St.publiee ? 'Pas encore publiée : les magasins saisissent encore leurs frais librement.'
      : (modifiee || St.brouillon ? 'Modifiée depuis la publication du ' + jour(St.publieLe) + ' : les magasins ont encore la structure d’avant.'
        : 'Publiée le ' + jour(St.publieLe) + (St.publiePar ? ' par ' + St.publiePar : '') + ' : chaque magasin la remplit dans Trésorerie › Frais.'),
    etatCls: !St.publiee || modifiee || St.brouillon ? 'mu' : 'ok',
    reprendre: occupe ? null : () => envoyer(app, 'reprendre', 'POST', '/frais-fixes/structure/reprendre', { structure: E, mois: D.mois }, (r, ok) => {
      if (!ok) { return; }
      const lus = (r.lus || []).map(l => l.nom + (l.lu ? ' (' + pl(l.lignes, 'ligne') + ')' : ' (pas de réponse)')).join(', ');
      app.setState({ ffS: r.structure, ffMsg: { cls: 'ok', txt: (r.ajoutes ? pl(r.ajoutes, 'poste') + ' ajouté' + (r.ajoutes > 1 ? 's' : '') : 'Aucun poste nouveau')
        + (r.cumules ? ' · ' + pl(r.cumules, 'libellé') + ' proposé' + (r.cumules > 1 ? 's' : '') + ' en « cumule aussi » : retirez ceux qui ne vont pas' : '') + ' · lu : ' + lus + '. Rien n’est encore gardé.' } });
    }),
    reprise: S.ffEnvoi === 'reprendre',
    garder: modifiee && !occupe ? () => envoyer(app, 'garder', 'PUT', '/frais-fixes/structure', { structure: E }, (r, ok) => { if (ok) { app.setState({ ffS: null, ffMsg: { cls: 'ok', txt: 'Brouillon gardé. Les magasins ne voient rien tant qu’il n’est pas publié.' } }); } }) : null,
    annuler: modifiee && !occupe ? () => app.setState({ ffS: null, ffMsg: null }) : null,
    publier: (modifiee || St.brouillon || !St.publiee) && retenus.length && !occupe ? () => app.setState({ ffConf: { titre: 'Publier la structure aux magasins ?',
      texte: 'Dans Trésorerie › Frais, chaque magasin ne pourra plus remplir que ' + (retenus.length > 1 ? 'ces ' + retenus.length + ' postes' : 'ce poste') + '. Ses autres lignes restent dans TF Buddy, hors structure, jusqu’à ce que vous les rattachiez ou les effaciez.' + dansTfb,
      bouton: 'Publier', oui: () => envoyer(app, 'publier', 'POST', '/frais-fixes/structure/publier', { structure: E }, (r, ok) => { if (ok) { app.setState({ ffS: null, ffMsg: { cls: 'ok', txt: 'Structure publiée : ' + pl(r.postes, 'poste') + ' à remplir par magasin.'
        + ((r.crees || []).length ? ' ' + pl(r.crees.length, 'type') + ' de frais créé' + (r.crees.length > 1 ? 's' : '') + ' dans TF Buddy.' : '') + ((r.renommes || []).length ? ' Renommé' + (r.renommes.length > 1 ? 's' : '') + ' dans TF Buddy : ' + r.renommes.join(', ') + '.' : '') } }); } }) } }) : null,
    publication: S.ffEnvoi === 'publier',
    cumul: E.postes.some(p => (p.aussi || []).length) ? '« Cumule aussi » : les lignes de TF Buddy qui portent ce libellé comptent dans le poste, dans tous les magasins.' : '',
    // Réécrire : la structure publiée seule (pas de changement en attente), tous les magasins, les mois de l'écran.
    reecrire: St.publiee && !modifiee && !St.brouillon ? (occupe ? null : () => {
      const mois = moisEcran().reverse(), M = D.magasins || [], cibles = [];
      M.forEach(m => mois.forEach(ym => cibles.push({ shop: m.id, nom: m.nom, mois: ym })));
      app.setState({ ffConf: { titre: 'Réécrire les lignes dans TF Buddy ?', bouton: 'Réécrire',
        texte: 'De ' + moisLib(mois[0]) + ' à ' + moisLib(mois[mois.length - 1]) + ', dans ' + (M.length > 1 ? 'les ' + M.length + ' magasins' : 'le magasin') + ' : chaque ligne qui compte dans un poste prend le nom et le type de ce poste. Les montants et les dates ne changent pas, le hors structure n’est pas touché. Le libellé d’origine est remplacé, sans retour.',
        oui: () => reecrire(app, cibles) } });
    }) : undefined,
    reecriture: S.ffEnvoi === 'reecrire' ? 'Réécriture… ' + (S.ffStd || '') : ''
  };
}

/* --- le réseau ---------------------------------------------------------------------------------------------------- */

function clsPct(haut, clos){ return !clos ? 'mu' : (haut ? 'ko' : 'ok'); }

function valsReseau(app, D, v){
  const M = D.magasins || [], modele = (M.find(m => m.vue) || {}).vue;
  if (!modele) { v.reseau = { vide: M.some(m => m.lu === false) ? 'TF Buddy n’a pas rendu les frais de ' + D.moisLib + '.' : 'Aucun magasin à lire.' }; return; }
  const cel = (m, fn) => !m.vue ? { vide: 'non lu', cls: 'mu' } : fn(m.vue);
  v.reseau = {
    cols: M.map(m => ({ nom: m.nom, ca: m.caHt != null ? 'CA hors TVA ' + eur0(m.caHt) : 'CA non lu', ouvrir: () => app.setState({ ffTab: String(m.id), ffMsg: null }) })),
    lignes: modele.groupes.map((g, i) => ({ nom: g.nom, repere: g.repere != null ? rep(g.repere) + ' %' : '',
      cells: M.map(m => cel(m, V => { const x = V.groupes[i]; return !x || !x.remplis ? { vide: 'pas rempli', cls: 'ko' } : { montant: eur0(x.ht), pct: x.pct != null ? pc(x.pct) : '', cls: clsPct(x.haut, D.clos) }; })) })),
    total: { repere: modele.repere != null ? rep(modele.repere) + ' %' : '',
      cells: M.map(m => cel(m, V => !V.remplis ? { vide: 'pas rempli', cls: 'ko' } : { montant: eur0(V.ht), pct: V.pct != null ? pc(V.pct) : '', cls: clsPct(V.haut, D.clos) })) },
    hors: M.map(m => cel(m, V => V.hors.length ? { txt: V.hors.length + ' · ' + eur0(V.horsTotal), cls: 'ko' } : { txt: '—', cls: 'mu' })),
    aRemplir: M.map(m => cel(m, V => V.aRemplir.length ? { txt: String(V.aRemplir.length), cls: 'ko' } : { txt: '—', cls: 'mu' })),
    verif: M.map(m => cel(m, () => !m.verif ? { txt: 'à vérifier', cls: D.clos ? 'ko' : 'mu' } : (m.verif.aJour ? { txt: 'vérifié le ' + jour(m.verif.le), cls: 'ok' } : { txt: 'modifié depuis le ' + jour(m.verif.le), cls: 'ko' }))),
    note: D.clos ? 'Sous chaque montant : sa part du CA hors TVA du mois, verte jusqu’au repère, rouge au-dessus.' : 'Mois en cours : le CA hors TVA est celui du mois à ce jour, la part ne se compare pas encore au repère.'
  };
}

/* --- un magasin --------------------------------------------------------------------------------------------------- */

function valsMagasin(app, D, v, m){
  const S = app.state, V = m.vue, occupe = !!S.ffEnvoi;
  if (!V) { v.magasin = { nom: m.nom, vide: 'TF Buddy n’a pas rendu les frais de ' + m.nom + ' pour ' + D.moisLib + '.' }; return; }
  const corps = plus => Object.assign({ shop: m.id, mois: D.mois }, plus);
  const postes = [];
  V.groupes.forEach(g => g.postes.forEach(p => postes.push(p)));
  const effacer = L => app.setState({ ffConf: { danger: true, bouton: 'Effacer dans TF Buddy',
    titre: L.length > 1 ? 'Effacer ces ' + L.length + ' lignes dans TF Buddy ?' : 'Effacer cette ligne dans TF Buddy ?',
    texte: L.slice(0, 6).map(l => l.description + ' · ' + eur(l.montant)).join(' ; ') + (L.length > 6 ? '…' : '') + '. ' + m.nom + ', ' + D.moisLib + ' : ' + (L.length > 1 ? 'elles sortent' : 'elle sort') + ' de tous les P&L, sans retour.',
    oui: () => envoyer(app, 'effacer', 'POST', '/frais-fixes/effacer', corps({ lignes: L.map(l => l.id) })) } });
  v.magasin = {
    nom: m.nom, sous: D.moisLib + ' · ' + (m.caHt != null ? 'CA hors TVA ' + eur0(m.caHt) + (D.clos ? '' : ' à ce jour') : 'CA hors TVA non lu'),
    tuiles: [
      { k: 'Structure de marque', v: V.remplis ? eur0(V.ht) : '—', s: V.pct != null ? pc(V.pct) + ' du CA hors TVA' + (V.repere != null ? ' · repère ' + rep(V.repere) + ' %' : '') : 'hors TVA', sCls: V.pct != null ? clsPct(V.haut, D.clos) : 'mu' },
      { k: 'À remplir', v: V.aRemplir.length ? pl(V.aRemplir.length, 'poste') : 'Tout est rempli', vCls: V.aRemplir.length ? 'ko' : 'ok', s: V.aRemplir.slice(0, 4).join(', ') + (V.aRemplir.length > 4 ? '…' : '') },
      { k: 'Hors structure', v: V.hors.length ? pl(V.hors.length, 'ligne') : 'Aucune ligne', vCls: V.hors.length ? 'ko' : 'ok', s: V.hors.length ? eur(V.horsTotal) + ' dans TF Buddy · à rattacher ou à effacer' : '' }],
    groupes: V.groupes.map(g => ({ nom: g.nom, pct: g.pct != null ? pc(g.pct) : '', pctCls: clsPct(g.haut, D.clos), repere: g.repere != null ? rep(g.repere) + ' %' : '', ht: g.remplis ? eur(g.ht) : '—',
      postes: g.postes.map(p => {
        const C = p.corrige, vide = p.montant == null;
        return { nom: p.nom, vide, tva: tvaTxt(p), ht: vide ? '—' : eur(p.ht), enCours: S.ffEnvoi === 'c' + p.id,
          note: [(p.cumul || []).map(c => c.nom + ' ' + eur(c.montant)).join(' + '), C ? 'corrigé le ' + jour(C.le) + (C.par ? ' par ' + C.par : '') : ''].filter(Boolean).join(' · '),
          saisi: C ? (C.saisi == null ? 'pas rempli' : eur(C.saisi)) : (vide ? 'pas rempli' : eur(p.montant)), barre: !!C, saisiKo: !C && vide,
          val: vide ? '' : nf(p.montant, 2), corr: !!C,
          poser: e => {
            const x = montantLu(e.target.value);
            if (Number.isNaN(x)) { app.setState({ ffMsg: { cls: 'ko', txt: 'Le montant de « ' + p.nom + ' » : un nombre, par exemple 1 234,56.' } }); return; }
            const neuf = x != null && x > 0 ? x : null;
            if (neuf === p.montant || (neuf != null && p.montant != null && Math.abs(neuf - p.montant) < 0.005)) { return; }
            envoyer(app, 'c' + p.id, 'POST', '/frais-fixes/corriger', corps({ poste: p.id, montant: neuf }));
          } };
      }) })),
    total: { ht: V.remplis ? eur(V.ht) : '—', pct: V.pct != null ? pc(V.pct) : '', pctCls: clsPct(V.haut, D.clos), repere: V.repere != null ? rep(V.repere) + ' %' : '', remplis: V.remplis + ' sur ' + V.postes },
    // Rattacher : le poste se choisit, puis « cette ligne » (elle seule, réécrite dans TF Buddy) ou « toujours » (le libellé
    // s'ajoute à ce que le poste cumule, dans tous les magasins : la structure change, pas TF Buddy).
    hors: V.hors.map(l => { const choisi = (S.ffRatt || {})[l.id] || ''; return { nom: l.description, type: l.typeNom, montant: eur(l.montant), enCours: S.ffEnvoi === 'r' + l.id,
      postes: postes.map(p => ({ id: p.id, nom: p.nom, on: p.id === choisi })),
      rattacher: e => app.setState({ ffRatt: Object.assign({}, S.ffRatt || {}, { [l.id]: e.target.value }), ffMsg: null }),
      cetteLigne: choisi && !occupe ? () => envoyer(app, 'r' + l.id, 'POST', '/frais-fixes/rattacher', corps({ ligne: l.id, poste: choisi }), () => app.setState({ ffRatt: null })) : null,
      toujours: choisi && !occupe ? () => envoyer(app, 'r' + l.id, 'POST', '/frais-fixes/cumuler', { libelle: l.description, poste: choisi, shop: m.id }, () => app.setState({ ffRatt: null })) : null,
      choisi: !!choisi,
      effacer: occupe ? null : () => effacer([l]) }; }),
    reecrire: m.aReecrire ? { txt: pl(m.aReecrire, 'ligne') + ' sous un autre libellé ou un autre type que ' + (m.aReecrire > 1 ? 'leur' : 'son') + ' poste.', enCours: S.ffEnvoi === 'reecrire',
      go: occupe ? null : () => app.setState({ ffConf: { titre: 'Réécrire ' + (m.aReecrire > 1 ? 'ces ' + m.aReecrire + ' lignes' : 'cette ligne') + ' dans TF Buddy ?', bouton: 'Réécrire',
        texte: m.nom + ', ' + D.moisLib + ' : ' + (m.aReecrire > 1 ? 'elles prennent' : 'elle prend') + ' le nom et le type de ' + (m.aReecrire > 1 ? 'leur' : 'son') + ' poste. Les montants et les dates ne changent pas. Le libellé d’origine est remplacé, sans retour.',
        oui: () => reecrire(app, [{ shop: m.id, nom: m.nom, mois: D.mois }]) } }) } : null,
    horsTotal: eur(V.horsTotal), horsN: pl(V.hors.length, 'ligne') + ' hors structure',
    toutEffacer: V.hors.length > 1 && !occupe ? () => effacer(V.hors) : null,
    effacement: S.ffEnvoi === 'effacer', occupe,
    verif: { txt: !m.verif ? '' : (m.verif.aJour ? 'vérifié le ' + jour(m.verif.le) + (m.verif.par ? ' par ' + m.verif.par : '') : 'modifié depuis la vérification du ' + jour(m.verif.le)),
      cls: m.verif && m.verif.aJour ? 'ok' : 'ko',
      bouton: m.verif && m.verif.aJour ? 'Retirer la vérification' : 'Marquer vérifié', plein: !(m.verif && m.verif.aJour),
      basculer: occupe ? null : () => envoyer(app, 'verifier', 'POST', '/frais-fixes/verifier', corps({ verifie: !(m.verif && m.verif.aJour) })) }
  };
}

export function valsFraisFixes(app, c){
  const S = app.state;
  charger(app, false);
  const LL = S.ffL || {};
  const D = LL.d && !LL.d.error ? LL.d : null;
  const v = { chargement: !!LL.chargement && !D, erreur: LL.d && LL.d.error ? (LL.d.error === 'injoignable' ? 'Le serveur du cockpit n’a pas répondu : réessayez dans un instant.' : LL.d.error) : null };
  c.ff = v;
  if (!D) { return; }
  const M = D.magasins || [], publiee = D.structure.publiee;
  let tab = S.ffTab || (publiee ? 'reseau' : 'structure');
  if (tab !== 'structure' && tab !== 'reseau' && !M.some(m => String(m.id) === tab)) { tab = 'reseau'; }
  const aller = t => () => app.setState({ ffTab: t, ffMsg: null });
  v.onglets = [{ nom: 'Structure', on: tab === 'structure', choisir: aller('structure') }, { nom: 'Réseau', on: tab === 'reseau', choisir: aller('reseau') }]
    .concat(M.map(m => ({ nom: m.nom, on: tab === String(m.id), choisir: aller(String(m.id)) })));
  // Les mois : celui en cours et les douze d'avant ; le mois lu y est toujours.
  const opts = moisEcran();
  if (opts.indexOf(D.mois) < 0) { opts.push(D.mois); opts.sort().reverse(); }
  v.mois = { options: opts.map(m => ({ val: m, nom: moisLib(m), on: m === D.mois })), choisir: e => app.setState({ ffMois: e.target.value, ffMsg: null }), lecture: !!LL.chargement,
    relire: LL.chargement ? null : () => { app.setState({ ffMsg: null }); charger(app, true); } };
  v.msg = S.ffMsg || null;
  v.indispo = D.indispo || null;
  const C = S.ffConf;
  v.conf = C ? { titre: C.titre, texte: C.texte, bouton: C.bouton, danger: !!C.danger, oui: C.oui, non: () => app.setState({ ffConf: null }) } : null;
  if (tab === 'structure') { v.vue = 'structure'; valsStructure(app, D, v); return; }
  if (!publiee) { v.vue = 'attente'; v.attente = { aller: aller('structure') }; return; }
  if (tab === 'reseau') { v.vue = 'reseau'; valsReseau(app, D, v); return; }
  v.vue = 'magasin';
  valsMagasin(app, D, v, M.find(m => String(m.id) === tab));
}
