/* Cockpit CEO — Complétude ERP › Recettes à corriger › « Coût incomplet · TF Buddy » (18/12/2026, Sam : « retravaille tout
 * le manque dans le cockpit de pilotage (recette, emballage…) » ; maquette docs/maquettes/cout-incomplet, « Fais avec reco »).
 * Le pourquoi d'un coût matière incomplet, pour le réseau, sur 30 jours : emballages, recettes, coût gardé à la vente
 * (« rien à faire »). Serveur : GET /verification/cout-incomplet, …/emballage?id= (consultant/src/cout_incomplet.php).
 * Les gestes sont ceux qui existent : la ligne de Recettes à corriger (rattacher, saisir le prix), le volet de la recette en
 * correction (sortir une ligne d'emballage, compléter), la fiche de la matière (son prix dans chaque magasin), Paramétrage
 * produits (l'emballage du produit). Gabarit : verification-cout-tpl.js ; style : verification.css (cim-). */
import { readOne } from './api.js';
import { ouvrirFiche } from './verification-fichemat-vals.js';

const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/[\u202f\u00a0]/g, '\u00a0');
const fE = (n, d) => n == null || isNaN(n) ? '—' : nf(n, d) + ' €';
const pc = n => n == null ? '—' : nf(n, 1) + ' %';
const heure = s => { const d = new Date(s || ''); return isNaN(d) ? '' : String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); };
const jjmm = s => { const t = String(s || ''); return t.length >= 10 ? t.slice(8, 10) + '/' + t.slice(5, 7) : ''; };
/** Les familles des pastilles : la cause du serveur → la pastille. */
const FAMILLE = { paquet: 'emballage', enRecette: 'emballage', sans: 'recette', formule: 'recette', vide: 'recette', config: 'recette', aLire: 'recette',
  prix: 'prix', pese: 'autre', supplement: 'autre', portion: 'autre', vente: 'vente' };
const PASTILLES = [['emballage', 'Emballage', 'var(--vr-ko)'], ['recette', 'Recette', '#5c1420'], ['prix', 'Matière sans prix', 'var(--vr-att)'],
  ['autre', 'Portion, poids, supplément', '#6f93bd'], ['vente', 'Coût gardé à la vente', '#a39789']];
const PREMIERES = 8;

function charger(app, force){
  const b = app.state.cinData;
  if (!force && b && (b.d || b.chargement)) { return; }
  if (app._cinEnCours && !force) { return; }
  app._cinEnCours = true;
  app.setState({ cinData: { chargement: true, d: b ? b.d : null } });
  readOne('/verification/cout-incomplet' + (force ? '?rafraichir=1' : '')).then(d => {
    app._cinEnCours = false;
    app.setState({ cinData: { chargement: false, d: d || { error: 'injoignable' } } });
  });
}

function ouvrirEmballage(app, id){
  app.setState({ cinEmb: { id, chargement: true } });
  readOne('/verification/cout-incomplet/emballage?id=' + encodeURIComponent(id)).then(d => {
    if (((app.state.cinEmb || {}).id) !== id) { return; }
    app.setState({ cinEmb: { id, d: d || { error: 'injoignable' } } });
  });
}

/** Le nombre de lignes à corriger (sans « coût gardé à la vente »), pour la bascule ; null tant que rien n'est lu. */
export function nCoutIncomplet(app){
  const d = (app.state.cinData || {}).d;
  if (!d || !d.lignes) { return null; }
  return (d.emballages || []).length + d.lignes.filter(l => l.groupe === 'recette' || (l.cause === 'paquet' && !l.pkg) || l.cause === 'enRecette').length;
}

/** Les magasins d'une ligne, en mots : « les 4 », « Corbais, Gosselies ». */
function magasinsTxt(m, mags){
  const ids = Object.keys(m || {});
  if (mags.length > 2 && ids.length === mags.length) { return 'les ' + ids.length; }
  return ids.map(id => (mags.find(x => x.id === id) || {}).nom || id).join(', ');
}

/** Le CSV de toutes les lignes (séparateur « ; », BOM pour Excel). */
function exporter(d){
  const q = v => '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
  const C = d.causes || {};
  const t = [['Produit', 'Catégorie', 'Cause', 'Groupe', 'Déduite', 'Emballage', 'Recette', 'Matières en cause', 'CA sans coût (30 j)'].map(q).join(';')];
  (d.lignes || []).forEach(l => t.push([l.nom, l.cat, (C[l.cause] || {}).nom || l.cause, l.groupe, l.deduit ? 'oui' : 'non', l.pkg || '', l.rid || '', (l.matieres || []).join(', '),
    String(l.ca).replace('.', ',')].map(q).join(';')));
  const blob = new Blob(['\ufeff' + t.join('\r\n')], { type: 'text/csv;charset=utf-8' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'cout-incomplet-' + String(d.lu || new Date().toISOString()).slice(0, 10) + '.csv';
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 2000);
}

/**
 * Les valeurs de l'onglet. `o` : les gestes que la page des recettes prête —
 * ouvrirRecette(pid, corriger) (le volet de la recette), allerLigne(pid, regle) (la ligne de Recettes à corriger, ou null).
 */
export function valsCoutIncomplet(app, o){
  const S = app.state;
  charger(app, false);
  const b = S.cinData || {};
  const brut = b.d || null;
  const d = brut && !brut.error && !brut.indispo ? brut : null;
  const v = {
    chargement: !!b.chargement && !d, relecture: !!b.chargement && !!d,
    erreur: brut && brut.error ? 'Le serveur du cockpit n’a pas répondu : réessayez dans un instant.' : null,
    indispo: brut && brut.indispo ? brut.motif : null,
    rafraichir: () => charger(app, true),
    tiroir: valsTiroir(app, o),
  };
  if (!d) { return v; }
  const mags = d.magasins || [];
  const shop = S.cinShop || '', fam = S.cinFam || '';
  const caDe = m => shop ? ((m || {})[shop] || 0) : Object.values(m || {}).reduce((s, x) => s + x, 0);
  const C = d.causes || {};
  const lignes = (d.lignes || []).filter(l => !shop || (l.magasins || {})[shop] != null);
  const parFam = {}; lignes.forEach(l => { const f = FAMILLE[l.cause] || 'recette'; parFam[f] = (parFam[f] || 0) + caDe(l.magasins); });
  const total = Object.values(parFam).reduce((s, x) => s + x, 0);
  const garder = l => !fam || (FAMILLE[l.cause] || 'recette') === fam;
  const plus = S.cinPlus || {};
  const basculerPlus = k => app.setState({ cinPlus: Object.assign({}, app.state.cinPlus, { [k]: !plus[k] }) });
  const choisirShop = id => app.setState({ cinShop: id });

  // La couverture : la part du CA dont TF Buddy connaît le coût, et chaque magasin.
  const R = d.reseau || {};
  const pctConnu = R.part == null ? null : 100 - R.part;
  const ton = p => p == null ? 'cim-mu' : (p >= 25 ? 'cim-ko' : (p >= 10 ? 'cim-att' : 'cim-ok'));
  v.cov = { pct: pc(pctConnu), largeur: pctConnu == null ? 0 : Math.max(0, Math.min(100, pctConnu)), ton: pctConnu == null ? 'mu' : (pctConnu >= 97 ? 'ok' : (pctConnu >= 90 ? 'att' : 'ko')),
    magasins: mags.map(m => ({ nom: m.nom, ca: fE(m.ca), sans: fE(m.sans), part: pc(m.part), ton: ton(m.part), lu: m.lu, on: shop === m.id, choisir: () => choisirShop(shop === m.id ? '' : m.id) })),
    reseau: { ca: fE(R.ca), sans: fE(R.sans), part: pc(R.part), ton: ton(R.part) } };
  v.pastilles = [{ nom: 'Tout', ca: fE(total), on: !fam, choisir: () => app.setState({ cinFam: '' }) }]
    .concat(PASTILLES.map(([id, nom, coul]) => ({ nom, coul, ca: fE(parFam[id] || 0), on: fam === id, choisir: () => app.setState({ cinFam: fam === id ? '' : id }) })));
  v.magasinsSel = [{ id: '', nom: 'Tous les magasins', on: !shop }].concat(mags.map(m => ({ id: m.id, nom: m.nom, on: shop === m.id })));
  v.choisirShop = choisirShop;

  // Les emballages : un par emballage (un emballage corrigé corrige tous ses produits), puis les lignes d'emballage dans une recette.
  const E = [];
  if (!fam || fam === 'emballage') {
    (d.emballages || []).filter(e => !shop || (e.magasins || {})[shop] != null).forEach(e => {
      const manq = e.manquantes || [];
      const ou = mx => mx.shops && mx.shops.length ? (mx.shops.length === mags.length && mags.length > 2 ? 'dans les ' + mx.shops.length + ' magasins' : 'à ' + mx.shops.map(id => (mags.find(x => x.id === id) || {}).nom || id).join(', ')) : '';
      const det = manq.length ? manq.slice(0, 2).map(mx => '« ' + mx.nom + ' » n’a pas de prix ' + ou(mx)).join(' ; ') + (manq.length > 2 ? ' ; et ' + (manq.length - 2) + ' autre' + (manq.length > 3 ? 's' : '') : '') + '.'
        : ((e.erreurs || []).length ? 'TF Buddy refuse l’emballage : ' + e.erreurs.slice(0, 2).join(' ; ') + '.' : (e.lu ? 'Le coût de l’emballage est incomplet.' : 'Les recettes de ces produits sont complètes : l’emballage est en cause (pas lu dans TF Buddy).'));
      const prods = (e.produits || []);
      E.push({ titre: e.nom || ('Emballage n° ' + e.id), sous: (e.nom ? 'n° ' + e.id + ' · ' : '') + prods.length + ' produit' + (prods.length > 1 ? 's' : ''),
        detail: det, ton: 'cim-ko', produits: prods.slice(0, 3).map(p => ({ nom: p.nom, ca: fE(p.ca) })), autres: Math.max(0, prods.length - 3),
        ca: fE(caDe(e.magasins)), caBrut: caDe(e.magasins), magasins: magasinsTxt(e.magasins, mags), deduit: !e.lu,
        action: { txt: 'Ouvrir l’emballage', p: true, faire: () => ouvrirEmballage(app, e.id) } });
    });
    lignes.filter(l => l.cause === 'enRecette' || (l.cause === 'paquet' && !l.pkg)).forEach(l => {
      const enR = l.cause === 'enRecette';
      E.push({ titre: l.nom, sous: enR ? 'recette ' + (l.rid || '') : (l.cat || ''),
        detail: enR ? 'Une ligne d’emballage est dans la recette' + ((l.matieres || []).length ? ' (« ' + l.matieres.join(' », « ') + ' »)' : '') + ' : TF Buddy la refuse. Elle sort de la recette ; l’emballage se règle sur le produit.'
          : 'TF Buddy dit l’emballage du produit invalide, mais le produit n’en a pas.', ton: 'cim-ko', produits: null, seul: true,
        ca: fE(caDe(l.magasins)), caBrut: caDe(l.magasins), magasins: magasinsTxt(l.magasins, mags), deduit: l.deduit,
        action: enR ? { txt: 'Sortir de la recette', p: true, faire: () => o.ouvrirRecette(l.pid, true) }
          : { txt: 'Paramétrage produits', p: false, faire: () => app.setState({ screen: 'paramProduits', ppPid: l.pid }) } });
    });
    E.sort((a, b2) => b2.caBrut - a.caBrut);
  }
  const section = (cle, L) => ({ lignes: plus[cle] ? L : L.slice(0, PREMIERES), reste: plus[cle] ? 0 : Math.max(0, L.length - PREMIERES),
    caReste: fE(L.slice(PREMIERES).reduce((s, x) => s + x.caBrut, 0)), ouvert: !!plus[cle] && L.length > PREMIERES, basculer: () => basculerPlus(cle),
    ca: fE(L.reduce((s, x) => s + x.caBrut, 0)), n: L.length });
  v.emballages = E.length ? section('emb', E) : null;

  // Les recettes : la cause, et le geste qui existe déjà.
  const geste = l => {
    const aller = regle => o.allerLigne(l.pid, regle);
    switch (l.cause) {
      case 'sans': return { txt: 'Rattacher une recette', p: true, faire: () => aller('sans') || o.ouvrirRecette(l.pid, false) };
      case 'formule': return { txt: 'Voir la formule', p: false, faire: () => aller('form') || app.setState({ screen: 'paramProduits', ppPid: l.pid }) };
      case 'vide': return { txt: 'Compléter la recette', p: true, faire: () => o.ouvrirRecette(l.pid, true) };
      case 'config': return { txt: 'Corriger la recette', p: true, faire: () => o.ouvrirRecette(l.pid, true) };
      case 'prix': return { txt: 'Poser le prix', p: true, faire: () => aller('prix') || o.ouvrirRecette(l.pid, false) };
      case 'portion': return { txt: 'Poser la portion', p: true, faire: () => aller('port') || app.setState({ screen: 'paramProduits', ppPid: l.pid }) };
      case 'pese': case 'supplement': return { txt: 'Paramétrage produits', p: false, faire: () => app.setState({ screen: 'paramProduits', ppPid: l.pid }) };
      case 'aLire': return { txt: 'Relire', p: false, faire: () => charger(app, true) };
      default: return null;
    }
  };
  const detail = l => {
    if (l.cause === 'prix' && (l.matieres || []).length) { return l.matieres.slice(0, 3).map(m => '« ' + m + ' »').join(', ') + (l.matieres.length > 1 ? ' n’ont' : ' n’a') + ' pas de prix.'; }
    if (l.cause === 'config' && (l.matieres || []).length) { return 'TF Buddy refuse la recette : ' + l.matieres.join(', ') + '.'; }
    if (l.cause === 'formule') { return 'Formule vendue comme un seul article, sans recette : ses produits doivent sortir sur le ticket.'; }
    if (l.cause === 'sans') { return 'Pas de recette dans TF Buddy.'; }
    const c = C[l.cause] || {};
    return c.explication ? c.explication.charAt(0).toUpperCase() + c.explication.slice(1) + '.' : '';
  };
  const ligneDe = l => ({ titre: l.nom, sous: l.cat || '', detail: detail(l), ton: l.cause === 'prix' ? 'cim-att' : (l.cause === 'aLire' ? 'cim-mu' : 'cim-rec'),
    ca: fE(caDe(l.magasins)), caBrut: caDe(l.magasins), magasins: magasinsTxt(l.magasins, mags), deduit: l.deduit, action: geste(l) });
  const RL = lignes.filter(l => l.groupe === 'recette' && garder(l)).map(ligneDe).sort((a, b2) => b2.caBrut - a.caBrut);
  v.recettes = RL.length ? section('rec', RL) : null;
  const VL = (!fam || fam === 'vente') ? lignes.filter(l => l.groupe === 'vente').map(l => Object.assign(ligneDe(l), { ton: 'cim-mu', detail: 'Coût enregistré incomplet au moment de la vente.', action: null }))
    .sort((a, b2) => b2.caBrut - a.caBrut) : [];
  v.vente = VL.length ? section('ven', VL) : null;
  v.rien = !v.emballages && !v.recettes && !v.vente;

  const rs = d.raisons || {};
  v.raisons = rs.refus ? 'TF Buddy ne rend pas le résumé du jour au compte du cockpit : les causes sont déduites de la recette et de l’emballage d’aujourd’hui (« déduite »).'
    : (rs.lues < rs.attendues ? rs.lues + ' jours de résumé lus sur ' + rs.attendues + ' : les autres se lisent avec « Relire » ; d’ici là, une cause sans raison lue est « déduite ».' : '');
  const rc = d.recettes || {};
  v.aLire = rc.aLire > 0 ? rc.aLire + ' recette' + (rc.aLire > 1 ? 's' : '') + ' pas encore lue' + (rc.aLire > 1 ? 's' : '') + ' : « Relire » les lit.' : '';
  v.periode = 'Ventes du ' + jjmm(d.du) + ' au ' + jjmm(d.au);
  v.lu = d.cache && d.cache.le ? 'lues dans TF Buddy à ' + heure(d.cache.le) : (d.lu ? 'lues dans TF Buddy à ' + heure(d.lu) : '');
  v.exporter = () => exporter(d);
  v.source = d.source || '';
  return v;
}

/** Le tiroir d'un emballage : ses matières et leur prix dans chaque magasin, ses produits. */
function valsTiroir(app, o){
  const T = app.state.cinEmb;
  if (!T) { return null; }
  const fermer = () => app.setState({ cinEmb: null });
  if (T.chargement) { return { chargement: true, titre: 'Emballage n° ' + T.id, fermer }; }
  const d = T.d || {};
  if (d.error || d.indispo) { return { erreur: d.motif || 'L’emballage n’a pas pu être lu.', titre: 'Emballage n° ' + T.id, fermer }; }
  const mags = d.magasins || [];
  const prods = d.produits && d.produits.length ? d.produits : (d.usages || []).map(u => ({ pid: u.pid, nom: u.nom, ca: null }));
  return {
    fermer, titre: d.nom || ('Emballage n° ' + d.id), sous: 'n° ' + d.id + ' · ' + prods.length + ' produit' + (prods.length > 1 ? 's' : '') + (d.ca != null ? ' · ' + fE(d.ca) + ' de ventes sans coût sur 30 jours' : ''),
    entetes: mags.map(m => m.nom),
    materiaux: (d.materiaux || []).map(m => {
      const px = mags.map(mg => { const x = (m.magasins || {})[mg.id]; return !x ? { txt: '—', ton: 'cim-mu' } : (x.prix == null ? { txt: 'pas de prix', ton: 'cim-ko' } : { txt: fE(x.prix, x.prix < 1 ? 4 : 2), ton: '' }); });
      const manque = px.some(p => p.ton === 'cim-ko');
      return { nom: m.nom, q: m.q == null ? '—' : nf(m.q, m.q % 1 ? 2 : 0), prix: px, manque,
        poser: manque && m.mid ? () => ouvrirFiche(app, m.mid) : null };
    }),
    couts: mags.map(m => !m.lu ? { txt: 'pas lu', ton: 'cim-mu' } : (m.complet ? { txt: fE(m.cout, 2), ton: '' } : { txt: 'incomplet', ton: 'cim-ko' })),
    erreurs: mags.filter(m => (m.erreurs || []).length).map(m => m.nom + ' : ' + m.erreurs.join(' ; ')),
    produits: prods.map(p => ({ nom: p.nom, ca: p.ca == null ? '—' : fE(p.ca), ouvrir: p.pid ? () => o.ouvrirRecette(p.pid, false) : null })),
    changer: prods.length && prods[0].pid ? () => app.setState({ screen: 'paramProduits', ppPid: prods[0].pid, cinEmb: null }) : null,
    source: d.source || '',
  };
}
