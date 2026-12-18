/* Dashboard magasin › Les chiffres › Rapports (03/12/2026, module 7 du transfert de TF Buddy ; Sam : « fais tout »). Le
 * menu « Analyses et rapports » du panel TF Buddy, en cinq onglets :
 *   - JOUR : le résumé des corrections du jour (avant, créées, annulées, effet net, après ; brut, TVA, net) et par mode
 *     de remboursement ; le rapport du jour (PDF au nouveau format, l'ancien à côté), les ventes et le flux de caisse (CSV).
 *     La TVA et le net sont ceux du rapport du jour, pas ceux du résumé de TF Buddy (TTC × taux, trop hauts ; audit du
 *     04/12/2026, bloquant 3) : là où le rapport ne les donne pas, la colonne dit « — » et une ligne dit pourquoi ;
 *   - MOIS : le même résumé pour le mois, en brut seul (le rapport du mois met 10 à 20 s à se lire), les corrections
 *     faites plus tard sur les ventes de ce mois, les factures reportées sur un autre mois (sortantes, entrantes, chacune
 *     son PDF) ; le rapport du mois, ses CSV (celui des ventes, le signe de ses différés remis au serveur ; plus d'ancien
 *     format, le même document, 16/12/2026) ;
 *   - PÉRIODE : du… au…, le flux de caisse et sa répartition (CSV) ;
 *   - VENTES ET MARGE : du… au…, le résumé (CA HT, coût matière, marge, marge %, le CA au coût inconnu) et les
 *     catégories ; le PDF et le CSV composés depuis les ventes par produit, l'original de TF Buddy à côté (05/12/2026,
 *     Sam : « refaire l'ux et fix les datas »). Depuis le 18/12/2026 (Sam : « Coder avec les recos » ; maquette
 *     `docs/maquettes/rapport-ventes-excel`) : trois listes à cocher (secteurs, catégories, produits) qui valent pour
 *     l'écran et les fichiers, filtrées et recomptées ici sans relire TF Buddy (`produits` de la route) ; « Jour par jour »
 *     (62 jours au plus, sinon la case est éteinte et dit pourquoi) et « Prix et marge » ; PDF (la somme), A4 en grand,
 *     CSV et Excel (les jetés y sont, pas à l'écran) ;
 *   - OBJECTIFS : les mesures du mois (ce qui dépend du magasin, ce que le réseau fixe), le réalisé, les trois seuils, le
 *     niveau, le mois d'avant et la tendance ; le PDF (composé) et le CSV. Le magasin ne les change pas.
 * Le lot 4 de la reprise (04/12/2026, audit E, confort 13, 14, 15) :
 *   - EFFICACITÉ : mois par mois sur une période (cette année, ce trimestre, 12 mois, une plage) : tickets, CA et N-1,
 *     Δ d'un mois à l'autre, B2B, webshop, panier, matière, personnel, pertes, résultat ; la valeur estimée du magasin ;
 *   - RÉSEAU : le magasin face au réseau au mois choisi (le mien, la moyenne, le meilleur, le rang, l'écart), sans le
 *     classement des autres magasins ;
 *   - les corrections d'un jour (Jour) et chaque correction faite plus tard (Mois) mènent à Caisse › Corrections
 *     (`aller('caisse', {onglet: 'corrections', mois, jour | correction, numero})`).
 * L'audit fonctionnel du 04/12/2026 (part 1, Différent et Confort ; numéros du rapport) : le Mois mène aussi aux
 * corrections faites ce mois-là (4) ; Réseau : articles par ticket en français, à une décimale, un écart arrondi à zéro
 * ni signé ni « moins bien » (5, 6, 13) ; factures reportées comptées comme TF Buddy (7) ; une lecture refusée au compte
 * le dit (9) ; modes de remboursement en français (11) ; pertes inconnues en « — » (12) ; aujourd'hui est celui de
 * Bruxelles, pas celui du navigateur (14).
 * Rien ne s'écrit ; rien au rail ; rien au téléphone. Tout se lit dans TF Buddy (panel/src/rapports_tfb.php :
 * GET /dashboard/rapports/{jour, mois, objectifs, reseau, efficacite}, GET /dashboard/rapports/document?type=…). Les rapports de ventes
 * s'ouvrent sans le compte du magasin ; les objectifs le demandent (tfb-magasin.js). Les classes de mise en page sont
 * celles de la Caisse (caisse.css, .cai-*), plus rapports.css (.rpt-*). Sobre : pas de badge, la couleur du texte dit
 * l'état (vert atteint, ocre moyen ou faible, bordeaux manqué, gris sans objectif).
 *
 * `window.DashRapports.racine(shop, {apiBase, onglet, onOnglet, onChoix, aller, intention})` rend l'élément du module, gardé d'un
 * rendu à l'autre ; `onChoix({rj, rm})` reçoit après chaque rendu le jour ou le mois choisi dans l'onglet ouvert (l'adresse,
 * décision 04 de l'audit du 04/12/2026) ; `relire()` relit l'onglet ouvert.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  // Le moins typographique, « −11,10 € » (05/12/2026, audit complet, part 3, D4) : toLocaleString écrit un trait d'union.
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ').replace(/^-/, '−');
  const fE = n => n == null ? '—' : nf(n, 2) + ' €';
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const fDA = s => s ? fD(s) + '/' + String(s).slice(0, 4) : '—';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const fM = m => /^\d{4}-\d{2}$/.test(m || '') ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : '—';
  const fJ = d => /^\d{4}-\d{2}-\d{2}$/.test(d || '') ? JOURS[new Date(d + 'T12:00:00').getDay()] + ' ' + (+d.slice(8, 10)) + ' ' + MOIS[+d.slice(5, 7) - 1] + ' ' + d.slice(0, 4) : '—';
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  // Aujourd'hui à Bruxelles, comme le serveur (rptAujourdhui) : un navigateur réglé sur un autre fuseau ne propose ni ne
  // refuse un jour de trop (audit du 04/12/2026, 14). 'en-CA' écrit AAAA-MM-JJ.
  const BXL = (() => { try { return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Brussels', year: 'numeric', month: '2-digit', day: '2-digit' }); } catch (e) { return null; } })();
  const AUJ = () => { const t = BXL ? BXL.format(new Date()) : ''; return /^\d{4}-\d{2}-\d{2}$/.test(t) ? t : ymd(new Date()); };
  const decaler = (d, n) => { const x = new Date(d + 'T12:00:00'); x.setDate(x.getDate() + n); return ymd(x); };
  const moisDecale = (m, n) => { const x = new Date(m + '-15T12:00:00'); x.setMonth(x.getMonth() + n); return ymd(x).slice(0, 7); };
  const jours = (du, au) => Math.round((new Date(au + 'T12:00:00') - new Date(du + 'T12:00:00')) / 86400000) + 1;
  const pl = (n, un, plusieurs) => Math.abs(n) > 1 ? plusieurs : un;
  const JOURS_MAX = 366;
  const ONGLETS = [['jour', 'Jour'], ['mois', 'Mois'], ['periode', 'Période'], ['marge', 'Ventes et marge'], ['efficacite', 'Efficacité'], ['objectifs', 'Objectifs'], ['reseau', 'Réseau']];
  const CSV = ['jour-csv', 'jour-caisse', 'mois-csv', 'mois-caisse', 'periode-caisse', 'periode-eclate', 'marge-csv', 'marge-xlsx', 'objectifs-csv'];   // se téléchargent
  const NIV = { good: 'cai-ok', medium: 'cai-att', medium_bad: 'cai-att', bad: 'cai-ko', no_target: 'cai-faible', no_data: 'cai-faible' };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'jour', onOnglet: null, aller: null, onChoix: null,
    D: {}, err: {}, lit: {}, msg: null, tele: {}, date: null, mois: null, du: null, au: null, mdu: null, mau: null, omois: null, tard: false,
    rmois: null, edu: null, eau: null, graphe: null,
    // Ventes et marge (18/12/2026) : les choix (secteurs, catégories, n° de produits ; vides : tout), les deux cases, la liste ouverte.
    ch: { s: [], c: [], p: [] }, jour: false, prix: true, dd: null, ddq: '' };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st);
  const { get } = C;
  const tfb = C.entetes;

  function lire(cle, chemin, prm, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(chemin, prm).then(d => { st.D[cle] = d; return d; })
      .catch(e => { st.err[cle] = e.message; st.D[cle] = e.corps && e.corps.refus ? e.corps : undefined; if (!st.D[cle]) { delete st.D[cle]; } })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  const R = {
    jour: (d, f) => lire('j|' + d, '/dashboard/rapports/jour', { date: d }, f),
    mois: (m, f) => lire('m|' + m, '/dashboard/rapports/mois', { mois: m }, f),
    objectifs: (m, f) => lire('o|' + m, '/dashboard/rapports/objectifs', { mois: m }, f),
    reseau: (m, f) => lire('r|' + m, '/dashboard/rapports/reseau', { mois: m }, f),
    reseauMois: (du, au, f) => lire('rm|' + du + '|' + au, '/dashboard/rapports/reseau/mois', { du, au }, f),
    efficacite: (du, au, f) => lire('e|' + du + '|' + au, '/dashboard/rapports/efficacite', { du, au }, f),
    marge: (du, au, f) => lire('g|' + du + '|' + au, '/dashboard/rapports/marge', { du, au }, f),
  };
  function charger(force) {
    if (st.onglet === 'jour') { return R.jour(st.date, force); }
    if (st.onglet === 'mois') { return R.mois(st.mois, force); }
    if (st.onglet === 'objectifs') { return R.objectifs(st.omois, force); }
    if (st.onglet === 'reseau') { return R.reseau(st.rmois, force); }
    if (st.onglet === 'efficacite') { return moisOk(st.edu, st.eau)[0] ? R.efficacite(st.edu, st.eau, force) : Promise.resolve(); }
    if (st.onglet === 'marge') { return periodeOk(st.mdu, st.mau)[0] ? R.marge(st.mdu, st.mau, force) : Promise.resolve(); }
    return Promise.resolve();
  }

  /** Un fichier : le PDF dans l'aperçu commun (doc.js) ; le CSV se télécharge. */
  function fichier(type, prm, titre) {
    const url = st.api + '/dashboard/rapports/document?' + new URLSearchParams(Object.assign({ shop: st.shop, type }, prm)).toString();
    const err = m => { st.msg = { err: m }; rendre(); };
    st.msg = null;
    if (!CSV.includes(type)) {
      if (!window.DashDoc) { err('L’aperçu des documents n’a pas été chargé.'); return; }
      // Ventes et marge est composé au cockpit : l'original de TF Buddy à côté (05/12/2026).
      window.DashDoc.ouvrir({ url, entetes: tfb, titre, original: type === 'marge-pdf', err });
      return;
    }
    if (st.tele[type]) { return; }
    st.tele[type] = true; rendre();
    tfb().then(h => fetch(url, { headers: h, credentials: 'same-origin' })).then(r => {
      if (!r.ok) { return r.json().catch(() => ({})).then(j => { throw new Error(j.error || ('erreur ' + r.status)); }); }
      return r.blob().then(b => {
        const nom = window.DashDoc && window.DashDoc._nomDe ? window.DashDoc._nomDe(r, titre, b.type) : titre + (type === 'marge-xlsx' ? '.xlsx' : '.csv');
        const u = URL.createObjectURL(b);
        if (window.DashDoc && window.DashDoc.telecharger) { window.DashDoc.telecharger(u, nom); } else { const a = document.createElement('a'); a.href = u; a.download = nom; document.body.appendChild(a); a.click(); a.remove(); }
        setTimeout(() => URL.revokeObjectURL(u), 60000);
        st.msg = { texte: nom + ' téléchargé.' };
      });
    }).catch(e => { st.msg = { err: e.message }; }).finally(() => { delete st.tele[type]; rendre(); });
  }

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────────────────────── */
  const carte = (h, cls) => `<section class="card table-card cai-carte${cls ? ' ' + cls : ''}"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="cai-res">${h}</p>`;
  const attente = t => C.attente(t);
  const titre = (t, sous) => `<div class="rpt-t"><h3 class="cai-titre2">${t}</h3>${sous ? `<span class="cai-aide">${sous}</span>` : ''}</div>`;
  function message() {
    const m = st.msg;
    if (!m) { return ''; }
    const t = String(m.err || m.texte || '');
    return `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}">${esc(t.charAt(0).toUpperCase() + t.slice(1))}</div>`;
  }
  function refus(D, err, quoi) {
    // Le refus des objectifs : le texte commun dit « les lire et les modifier », or le magasin ne les modifie pas.
    const texte = D && D.refus ? `TF Buddy n’ouvre ${quoi} qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS) pour les lire ici.`
      : (D && (D.texte || D.motif || D.error)) || err || ('TF Buddy ne donne pas ' + quoi + '.');
    const connecter = !!(D && D.refus);
    return C.refus(C.maj(texte), connecter, `
      ${connecter ? `<p class="cai-aide">Les rapports de ventes, eux, s’ouvrent sans ce compte.${/objectifs/.test(quoi) ? ' Les objectifs se fixent dans TF Buddy par le consultant ou le réseau.' : ''}</p>` : ''}`);
  }
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  function tete(outils) {
    return `<div class="cai-tete"><nav class="page-tabs cai-tabs" aria-label="Onglets">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav>${outils ? `<div class="cai-outils">${outils}</div>` : ''}</div>`;
  }
  const choixJour = () => `<span class="cai-jour"><button type="button" class="btn btn--ghost btn--sm" data-act="pas" data-v="-1" aria-label="Jour d’avant">‹</button>
    <input type="date" class="cai-date" data-champ="date" value="${esc(st.date)}" max="${AUJ()}" aria-label="Jour">
    <button type="button" class="btn btn--ghost btn--sm" data-act="pas" data-v="1" aria-label="Jour d’après"${st.date >= AUJ() ? ' disabled' : ''}>›</button></span>`;
  const choixMois = (champ, v) => `<span class="cai-jour"><button type="button" class="btn btn--ghost btn--sm" data-act="mpas" data-champ2="${champ}" data-v="-1" aria-label="Mois d’avant">‹</button>
    <input type="month" class="cai-date" data-champ="${champ}" value="${esc(v)}" max="${AUJ().slice(0, 7)}" aria-label="Mois">
    <button type="button" class="btn btn--ghost btn--sm" data-act="mpas" data-champ2="${champ}" data-v="1" aria-label="Mois d’après"${v >= AUJ().slice(0, 7) ? ' disabled' : ''}>›</button></span>`;
  const choixPeriode = (a, b) => `<label class="field cai-champ">Du <input type="date" class="cai-date" data-champ="${a}" value="${esc(st[a])}" max="${AUJ()}"></label>
    <label class="field cai-champ">au <input type="date" class="cai-date" data-champ="${b}" value="${esc(st[b])}" max="${AUJ()}"></label>`;
  /** Un bouton de fichier ; un CSV en cours de téléchargement montre qu'il travaille. */
  const btnF = (type, prm, lib, titreDoc, prim) => `<button type="button" class="btn ${prim ? 'btn--primary' : 'btn--ghost'} btn--sm${st.tele[type] ? ' is-busy' : ''}" data-act="fichier" data-type="${type}" data-prm="${esc(JSON.stringify(prm))}" data-titre="${esc(titreDoc)}"${st.tele[type] ? ' disabled' : ''}>${lib}</button>`;
  const lienF = (type, prm, lib, titreDoc) => `<button type="button" class="linklike" data-act="fichier" data-type="${type}" data-prm="${esc(JSON.stringify(prm))}" data-titre="${esc(titreDoc)}">${lib}</button>`;
  const fichiers = (aide, btns) => `<div class="cai-barre rpt-fichiers"><span class="cai-aide">${aide}</span><span class="cai-btns">${btns}</span></div>`;

  /** Un montant signé : une correction réduit les ventes (bordeaux), une annulation les rend (vert). */
  const sg = (v, cls) => v == null ? '<span class="cai-faible">—</span>' : (Math.abs(v) < 0.005 ? `<span class="cai-faible">${fE(0)}</span>` : `<span class="${cls || ''}">${v > 0 && cls ? '+' : ''}${fE(v)}</span>`);
  /**
   * Le résumé des corrections : avant, créées, annulées, effet net, après ; brut, et la TVA et le net quand le rapport de
   * TF Buddy les donne (`tvaDe`, rapports_tfb.php › rptCorrections). Sinon le brut seul, et la ligne dessous dit pourquoi.
   */
  function tableCorrections(C) {
    const L = [['avant', 'Ventes avant corrections', ''], ['creees', `Corrections créées <span class="sub">${C.nCreees} ${pl(C.nCreees, 'correction', 'corrections')}</span>`, 'cai-ko'],
      ['annulees', `Corrections annulées <span class="sub">${C.nAnnulees} ${pl(C.nAnnulees, 'annulation', 'annulations')}</span>`, 'cai-ok'], ['effet', 'Effet net des corrections', 'cai-ko'], ['apres', 'Ventes après corrections', '']];
    const cols = C.tvaDe ? [['brut', 'Brut'], ['tva', 'TVA'], ['net', 'Net']] : [['brut', 'Brut']];
    const lignes = L.map(([k, lib, cls]) => {
      const x = C[k] || {}, tot = k === 'apres';
      const c = k === 'effet' ? ((x.brut || 0) > 0 ? 'cai-ok' : 'cai-ko') : cls;
      return `<tr class="${tot ? 'cai-tot' : ''}"><td>${lib}</td>${cols.map(([f]) => `<td class="num">${cls || k === 'effet' ? sg(x[f], c) : fE(x[f])}</td>`).join('')}</tr>`;
    }).join('');
    return carte(`<table><thead><tr><th>Corrections</th>${cols.map(([, t]) => `<th class="num">${t}</th>`).join('')}</tr></thead><tbody>${lignes}</tbody></table>`) + noteTva(C);
  }
  /** D'où viennent la TVA et le net, ou pourquoi ils ne sont pas là : une ligne, sous le tableau. */
  function noteTva(C) {
    const corr = [C.creees, C.annulees, C.effet].some(x => x && x.brut && Math.abs(x.brut) >= 0.005);
    const t = C.tvaDe === 'rapport'
      ? 'TVA et net du rapport du jour. ' + (corr ? 'Ceux des corrections ne sont pas montrés : TF Buddy les calcule sur le TTC (TTC × taux), trop hauts.' : 'Ceux du résumé de TF Buddy (TTC × taux) sont trop hauts : ils ne sont pas repris.')
      : C.tvaSans === 'mois' ? 'TVA et net : dans le rapport du mois (PDF). Ceux du résumé de TF Buddy (TTC × taux) sont trop hauts, et lire le rapport ici prendrait 10 à 20 s.'
        : C.tvaSans === 'ecart' ? 'TVA et net : une vente est passée pendant la lecture, relisez ; ils sont aussi dans le rapport du jour (PDF).'
          : 'TVA et net : dans le rapport du jour (PDF), que TF Buddy n’a pas rendu ici ; ceux de son résumé (TTC × taux) sont trop hauts.';
    return `<p class="cai-aide rpt-note">${t}</p>`;
  }
  function tableModes(C) {
    if (!C.modes.length) { return `<div class="cai-vide card">Aucune correction rendue${C.nCreees ? '' : ' : rien n’a été remboursé'}.</div>`; }
    const t = C.modes.reduce((s, m) => ({ creees: s.creees + m.creees, annulees: s.annulees + m.annulees, effet: s.effet + m.effet }), { creees: 0, annulees: 0, effet: 0 });
    const lignes = C.modes.map(m => `<tr><td>${esc(m.mode)}</td><td class="num">${sg(m.creees, 'cai-ko')}</td><td class="num">${sg(m.annulees, 'cai-ok')}</td><td class="num">${sg(m.effet, m.effet > 0 ? 'cai-ok' : 'cai-ko')}</td></tr>`).join('');
    return carte(`<table><thead><tr><th>Rendu en</th><th class="num">Créées</th><th class="num">Annulées</th><th class="num">Effet net</th></tr></thead><tbody>${lignes}
      ${C.modes.length > 1 ? `<tr class="cai-tot"><td>Total</td><td class="num">${sg(t.creees, 'cai-ko')}</td><td class="num">${sg(t.annulees, 'cai-ok')}</td><td class="num">${sg(t.effet, t.effet > 0 ? 'cai-ok' : 'cai-ko')}</td></tr>` : ''}</tbody></table>`);
  }
  /** La phrase du résumé : les ventes après corrections et ce que les corrections ont changé. */
  function phrase(C, quand) {
    if (!C) { return resume(`TF Buddy n’a pas de résumé des ventes pour ${quand}.`); }
    const e = (C.effet || {}).brut || 0;
    return resume(`${quand.charAt(0).toUpperCase() + quand.slice(1)} : ${fE((C.apres || {}).brut)} de ventes après corrections (brut, TVA comprise). `
      + (C.nCreees || C.nAnnulees ? `${C.nCreees} ${pl(C.nCreees, 'correction', 'corrections')}${C.nAnnulees ? `, ${C.nAnnulees} ${pl(C.nAnnulees, 'annulée', 'annulées')}` : ''} : ${e > 0 ? '+' : ''}${fE(e)} sur les ventes de la caisse.` : 'Aucune correction.'));
  }

  /* ── Jour ───────────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageJour() {
    const d = st.date, P = { date: d }, nom = fJ(d);
    const fic = fichiers('Les rapports de TF Buddy, tels quels : le rapport du jour est celui de la caisse.',
      btnF('jour-pdf', P, 'Rapport du jour (PDF)', 'Rapport du jour', true) + btnF('jour-csv', P, 'Ventes (CSV)', 'Ventes du jour') + btnF('jour-caisse', P, 'Flux de caisse (CSV)', 'Flux de caisse du jour')
      + lienF('jour-pdf-ancien', P, 'ancien format', 'Rapport du jour, ancien format'));
    const [D, vide] = pret('j|' + d, 'le résumé du jour');
    if (!D) { return tete(choixJour()) + fic + vide; }
    const C = D.corrections;
    // Les corrections faites ce jour-là, dans Caisse › Corrections (lot 4, confort 15 ; le panel : `created_from = created_to`).
    const voir = C && (C.nCreees || C.nAnnulees) && st.aller ? `<p class="cai-aide rpt-lien"><button type="button" class="linklike" data-act="corr-jour">Voir les corrections faites ce jour-là</button> dans Caisse › Corrections</p>` : '';
    return tete(choixJour()) + phrase(C, 'le ' + nom) + voir + fic + (C ? `<div class="rpt-2"><div>${tableCorrections(C)}</div><div class="cai-col">${titre('Par mode de remboursement')}${tableModes(C)}</div></div>` : '');
  }

  /* ── Mois ───────────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageMois() {
    const m = st.mois, P = { mois: m }, nom = fM(m);
    // Plus d'« ancien format » : TF Buddy y rend le même document que le nouveau ; le CSV des ventes a le signe de ses
    // différés remis au serveur, d'où « tels quels » retiré (16/12/2026, docs/maquettes/rapport-mois-csv).
    const fic = fichiers('Les rapports de TF Buddy. Le flux de caisse du mois s’ajoute à ceux du panel.',
      btnF('mois-pdf', P, 'Rapport du mois (PDF)', 'Rapport du mois', true) + btnF('mois-csv', P, 'Ventes (CSV)', 'Ventes du mois') + btnF('mois-caisse', P, 'Flux de caisse (CSV)', 'Flux de caisse du mois'));
    const [D, vide] = pret('m|' + m, 'le résumé du mois');
    if (!D) { return tete(choixMois('mois', m)) + fic + vide; }
    const C = D.corrections;
    // Les corrections faites ce mois-là, dans Caisse › Corrections (audit du 04/12/2026, 4 ; le panel : `created_from` et
    // `created_to` aux bornes du mois). Même règle que le Jour : seulement s'il y en a.
    const voir = C && (C.nCreees || C.nAnnulees) && st.aller ? `<p class="cai-aide rpt-lien"><button type="button" class="linklike" data-act="corr-mois">Voir les corrections faites ce mois-là</button> dans Caisse › Corrections</p>` : '';
    const haut = C ? `<div class="rpt-2"><div>${tableCorrections(C)}</div><div class="cai-col">${titre('Par mode de remboursement')}${tableModes(C)}</div></div>` : '';
    const P2 = D.pourquoi || {};
    return tete(choixMois('mois', m)) + phrase(C, nom) + voir + fic + haut + blocTard(D.tard, nom, P2.tard) + blocReports(D.reports, m, P2.reports);
  }
  /**
   * Pourquoi une lecture du mois manque (rapports_tfb.php › rptPourquoi ; audit du 04/12/2026, 9) : l'accès refusé au
   * compte (le compte du magasin à connecter, sa session à renouveler) ou TF Buddy muet, avec sa réponse.
   */
  function manque(W, quoi) {
    if (W && W.refus) {
      const t = W.expire ? `La session TF Buddy du magasin a expiré : reconnectez-la pour lire ${quoi}.`
        : W.magasin ? `Le compte TF Buddy connecté n’a pas accès ${quoi.replace(/^les /, 'aux ')} de ce magasin.`
          : `Les comptes du cockpit n’ont pas accès ${quoi.replace(/^les /, 'aux ')}.`;
      return `<div class="cai-vide card">${esc(t)}${W.magasin && !W.expire ? '' : C.LIEN}</div>`;
    }
    return attente(`TF Buddy ne rend pas ${quoi} de ce mois${W && W.motif ? ' (' + W.motif + ')' : ''}.`);
  }
  /** Les corrections faites plus tard (après la fin du jour de la vente) sur les ventes de ce mois. */
  function blocTard(T, nom, W) {
    if (!T) { return titre('Corrections faites plus tard') + manque(W, 'les corrections faites plus tard'); }
    const sous = T.n ? `${T.n} ${pl(T.n, 'correction', 'corrections')} : ${sg(T.creees, 'cai-ko')} créées, ${sg(T.annulees, 'cai-ok')} annulées, effet net ${sg(T.effet, T.effet > 0 ? 'cai-ok' : 'cai-ko')}` : '';
    if (!T.lignes.length) { return titre('Corrections faites plus tard', sous) + `<div class="cai-vide card">Aucune vente de ${esc(nom)} n’a été corrigée après coup.</div>`; }
    const voir = st.tard ? T.lignes : T.lignes.slice(0, 8);
    const num = x => st.aller && x.id && x.correction ? `<button type="button" class="linklike" data-act="corr" data-id="${x.id}" data-mois="${esc(x.correction.slice(0, 7))}" data-num="${esc(x.numero)}" title="Ouvrir dans Caisse › Corrections">${esc(x.numero)}</button>` : esc(x.numero);
    const lignes = voir.map(x => `<tr><td>${num(x)}${x.ticket ? `<span class="sub">ticket ${esc(x.ticket)}</span>` : ''}</td><td>${fDA(x.vente)}</td><td>${fDA(x.correction)}${x.annulation ? `<span class="sub cai-ok">annulée le ${fDA(x.annulation)}</span>` : ''}</td>
      <td class="num">${sg(x.creee, 'cai-ko')}</td><td class="num">${sg(x.annulee, 'cai-ok')}</td><td class="num">${sg(x.effet, x.effet > 0 ? 'cai-ok' : 'cai-ko')}</td></tr>`).join('');
    const plus = T.lignes.length > voir.length ? `<tr><td colspan="6" class="cai-plus"><button type="button" class="linklike" data-act="tard">Voir les ${T.lignes.length} corrections</button></td></tr>` : '';
    // Les ventes de ce mois corrigées plus tard, toutes dans Caisse › Corrections (décision 01 de l'audit du 04/12/2026,
    // `docs/maquettes/decisions-audit/01-…`) : par date de vente, les seules corrections faites un autre jour (`tard`).
    const tout = st.aller ? `<p class="cai-aide rpt-lien"><button type="button" class="linklike" data-act="corr-tard">Voir les ventes de ce mois corrigées plus tard</button> dans Caisse › Corrections</p>` : '';
    return titre('Corrections faites plus tard', sous + ' · elles changent les chiffres du mois après sa clôture') + tout
      + carte(`<table><thead><tr><th>Correction</th><th>Vente du</th><th>Corrigée le</th><th class="num">Créée</th><th class="num">Annulée</th><th class="num">Effet net</th></tr></thead><tbody>${lignes}${plus}</tbody></table>`);
  }
  /**
   * Les factures reportées : établies sur un autre mois que celui de leurs ventes. Comptées comme TF Buddy les compte
   * (factures, tickets ; audit du 04/12/2026, 7) : une facture sur deux mois de ventes a deux lignes, une par mois.
   */
  function blocReports(P, m, W) {
    if (!P) { return titre('Factures reportées') + manque(W, 'les factures reportées'); }
    const K = P.compte || {};
    const sens = (L, lib, type, vide, dir) => {
      const k = K[type === 'reports-sortantes' ? 'sortantes' : 'entrantes'] || { factures: new Set(L.map(x => x.facture)).size, tickets: null, brut: L.reduce((s, x) => s + x.brut, 0) };
      const corps = L.length ? `<table class="cai-mini"><thead><tr><th>Facture</th><th>Client</th><th>${dir}</th><th class="num">Brut</th></tr></thead><tbody>${L.map(x => `<tr><td>${esc(x.facture)}</td><td>${esc(x.client || '—')}</td><td>${esc(fM(type === 'reports-sortantes' ? x.vers : x.de))}</td><td class="num">${fE(x.brut)}</td></tr>`).join('')}</tbody></table>`
        : `<p class="cai-aide">${vide}</p>`;
      const n = L.length ? ` <span class="cai-aide">${k.factures} ${pl(k.factures, 'facture', 'factures')}${k.tickets != null ? ` · ${k.tickets} ${pl(k.tickets, 'ticket', 'tickets')}` : ''} · ${fE(k.brut)}</span>` : '';
      return `<section class="card rpt-sens"><div class="rpt-sens-t"><span>${lib}${n}</span>${L.length ? lienF(type, { mois: m }, 'PDF', lib) : ''}</div>${corps}</section>`;
    };
    return titre('Factures reportées', 'une facture établie un autre mois que ses ventes compte dans le mois de la facture')
      + `<div class="rpt-2 rpt-2-egal">${sens(P.sortantes, 'Sorties de ce mois', 'reports-sortantes', 'Aucune vente de ce mois facturée un autre mois.', 'Facturée en')}${sens(P.entrantes, 'Entrées dans ce mois', 'reports-entrantes', 'Aucune vente d’un autre mois facturée ce mois-ci.', 'Ventes de')}</div>`;
  }

  /* ── Période, Ventes et marge ───────────────────────────────────────────────────────────────────────────────── */
  /** Les dates d'une période : [ok, texte de l'erreur]. Contrôlées comme au serveur. */
  function periodeOk(du, au) {
    if (!du || !au) { return [false, 'Choisissez deux dates.']; }
    if (du > au) { return [false, 'La date de début vient après celle de fin.']; }
    if (au > AUJ()) { return [false, 'La période ne peut pas finir dans le futur.']; }
    if (jours(du, au) > JOURS_MAX) { return [false, `Une période d’au plus ${JOURS_MAX} jours.`]; }
    return [true, ''];
  }
  function raccourcis(a, b) {
    const auj = AUJ(), m0 = auj.slice(0, 7), mp = moisDecale(m0, -1);
    const fin = mp + '-' + String(new Date(+mp.slice(0, 4), +mp.slice(5, 7), 0).getDate()).padStart(2, '0');
    const L = [['Ce mois-ci', m0 + '-01', auj], ['Le mois d’avant', mp + '-01', fin], ['Les 7 derniers jours', decaler(auj, -6), auj], ['Cette année', auj.slice(0, 4) + '-01-01', auj]];
    return `<span class="rpt-racc">${L.map(([l, du, au]) => `<button type="button" class="linklike${st[a] === du && st[b] === au ? ' rpt-on' : ''}" data-act="racc" data-a="${a}" data-b="${b}" data-du="${du}" data-au="${au}">${l}</button>`).join(' · ')}</span>`;
  }
  function pagePeriode() {
    const [ok, e] = periodeOk(st.du, st.au), P = { du: st.du, au: st.au };
    const n = ok ? jours(st.du, st.au) : 0;
    const corps = `<section class="card cai-form rpt-form">
      <div class="rpt-ligne"><p class="cai-lab">Le flux de caisse d’une période</p>${raccourcis('du', 'au')}</div>
      <p class="cai-rem">Du ${esc(fJ(st.du))} au ${esc(fJ(st.au))}${ok ? ` · ${n} ${pl(n, 'jour', 'jours')}` : ''}.</p>
      ${ok ? '' : `<p class="cai-aide cai-ko">${esc(e)}</p>`}
      <div class="cai-acts rpt-acts">${ok ? btnF('periode-caisse', P, 'Flux de caisse (CSV)', 'Flux de caisse', true) + btnF('periode-eclate', P, 'Répartition des flux (CSV)', 'Répartition des flux de caisse') : ''}</div>
      <p class="cai-aide">Les deux fichiers de la page « Rapport personnalisé » de TF Buddy, tels quels : le flux de caisse de la période, et le même réparti comme TF Buddy le découpe. Le rapport du jour et celui du mois sont dans leurs onglets.</p></section>`;
    return tete(choixPeriode('du', 'au')) + corps;
  }
  /**
   * Ventes et marge (05/12/2026, Sam : « refaire l'ux et fix les datas ») : le résumé et les catégories, lus dans les
   * ventes par produit de TF Buddy (rapports_tfb.php › ep_rapports_marge). Coût, marge et marge % sur les seuls produits
   * au coût connu ; un produit au coût inconnu compte dans le CA, dit à part. Le détail par produit est dans le PDF.
   */
  const pc1 = v => v == null ? '—' : nf(v, 1) + ' %';
  function chiffresMarge(t) {
    const rien = '<span class="cai-faible">—</span>';
    return `<td class="num">${nf(t.qte, t.qte % 1 ? 1 : 0)}</td><td class="num">${fE(t.ca)}</td><td class="num">${t.cout == null ? rien : fE(t.cout)}</td>
      <td class="num">${t.marge == null ? rien : fE(t.marge)}</td><td class="num">${t.pct == null ? rien : pc1(t.pct)}</td>
      <td class="num">${t.nInconnu ? `<span class="cai-att">${fE(t.caInconnu)}</span>` : rien}</td>`;
  }
  /* Les choix de Ventes et marge (18/12/2026). Un produit passe s'il est dans les secteurs, les catégories et les produits
   * cochés (une liste vide : tout) ; la règle de rvfGarde (rapport_ventes_fichiers.php). */
  const SANS_SECTEUR = 'Sans secteur';
  const garde = (p, ch) => (!ch.s.length || ch.s.includes(p.secteur)) && (!ch.c.length || ch.c.includes(p.cat)) && (!ch.p.length || ch.p.includes(p.id));
  const choisi = () => st.ch.s.length + st.ch.c.length + st.ch.p.length > 0;
  const triFr = (a, b) => String(a).localeCompare(String(b), 'fr', { sensitivity: 'base' });
  /** Le total de rptMargeTotal : quantités et CA de tout ; coût, marge et marge % des seuls produits au coût connu. */
  function totalMarge(P) {
    const t = { qte: 0, ca: 0, caConnu: 0, cout: 0, caInconnu: 0, n: 0, nInconnu: 0 };
    P.forEach(p => { t.qte += p.qte; t.ca += p.ca; t.n++; if (p.cout == null) { t.caInconnu += p.ca; t.nInconnu++; } else { t.caConnu += p.ca; t.cout += p.cout; } });
    const r2 = x => Math.round(x * 100) / 100;
    ['ca', 'caConnu', 'cout', 'caInconnu'].forEach(k => { t[k] = r2(t[k]); }); t.qte = Math.round(t.qte * 1000) / 1000;
    const connu = t.n > t.nInconnu;
    t.marge = connu ? r2(t.caConnu - t.cout) : null;
    t.pct = connu && t.caConnu > 0 ? Math.round((t.caConnu - t.cout) / t.caConnu * 1000) / 10 : null;
    t.partInconnu = t.ca > 0 ? Math.round(t.caInconnu / t.ca * 1000) / 10 : null;
    if (!connu) { t.cout = null; }
    return t;
  }
  /** Les produits retenus → {resume, groupes[{nom, tot, categories[{nom, tot}]}]}, du plus gros CA au plus petit (rptMargeDe). */
  function margeDe(P) {
    const G = new Map();
    P.forEach(p => { if (!G.has(p.groupe)) { G.set(p.groupe, new Map()); } const C = G.get(p.groupe); if (!C.has(p.cat)) { C.set(p.cat, []); } C.get(p.cat).push(p); });
    const parCa = (a, b) => b.tot.ca - a.tot.ca || triFr(a.nom, b.nom);
    const groupes = [...G].map(([g, C]) => ({ nom: g, tot: totalMarge([...C.values()].flat()), categories: [...C].map(([c, L]) => ({ nom: c, tot: totalMarge(L) })).sort(parCa) })).sort(parCa);
    return { resume: totalMarge(P), groupes };
  }
  /** Les options d'une liste : [{v, lib, n, h (intertitre)}], d'après les choix des listes au-dessus. */
  function options(D, k) {
    const P = D.produits || [];
    if (k === 's') {
      const n = new Map(); P.forEach(p => { if (!n.has(p.secteur)) { n.set(p.secteur, new Set()); } n.get(p.secteur).add(p.id); });
      return [...n.keys()].sort((a, b) => (a === SANS_SECTEUR) - (b === SANS_SECTEUR) || triFr(a, b)).map(v => ({ v, lib: v, n: n.get(v).size }));
    }
    const Q = P.filter(p => garde(p, { s: st.ch.s, c: k === 'p' ? st.ch.c : [], p: [] }));
    if (k === 'c') {
      const n = new Map(); Q.forEach(p => { const x = p.groupe + '\u001f' + p.cat; if (!n.has(x)) { n.set(x, new Set()); } n.get(x).add(p.id); });
      return [...n.keys()].sort((a, b) => triFr(a, b)).map(x => { const [h, v] = x.split('\u001f'); return { v, lib: v, n: n.get(x).size, h }; });
    }
    const vus = new Map(); Q.forEach(p => { if (!vus.has(p.id)) { vus.set(p.id, p); } });
    return [...vus.values()].sort((a, b) => triFr(a.cat, b.cat) || triFr(a.nom, b.nom)).map(p => ({ v: p.id, lib: p.nom.replace(/ · .*$/, ''), h: p.cat }));
  }
  /** Ce qui est coché et n'est plus proposé (un secteur décoché) sort des choix. */
  function elaguer(D) {
    const c = new Set(options(D, 'c').map(o => o.v)); st.ch.c = st.ch.c.filter(v => c.has(v));
    const p = new Set(options(D, 'p').map(o => o.v)); st.ch.p = st.ch.p.filter(v => p.has(v));
  }
  const NOMS = { s: ['Secteurs', 'tous', 'secteur', 'secteurs'], c: ['Catégories', 'toutes', 'catégorie', 'catégories'], p: ['Produits', 'tous', 'produit', 'produits'] };
  function valeurDd(D, k) {
    const L = st.ch[k], N = NOMS[k];
    if (!L.length) { return N[1]; }
    if (k === 'p') { const o = options(D, 'p').find(x => x.v === L[0]); return L.length === 1 && o ? o.lib : L.length + ' ' + pl(L.length, N[2], N[3]); }
    return L.length <= 3 ? L.join(', ') : L.length + ' ' + N[3];
  }
  const surligne = (t, q) => { if (!q) { return esc(t); } const i = t.toLowerCase().indexOf(q.toLowerCase()); return i < 0 ? esc(t) : esc(t.slice(0, i)) + '<mark>' + esc(t.slice(i, i + q.length)) + '</mark>' + esc(t.slice(i + q.length)); };
  /** La liste d'une case déroulée : les options cherchées, leurs intertitres, la ligne du pied. */
  function listeDd(D, k) {
    const q = st.ddq.trim(), O = options(D, k).filter(o => !q || o.lib.toLowerCase().includes(q.toLowerCase()));
    let h = '', der = null;
    O.forEach(o => {
      if (o.h && o.h !== der) { h += `<li class="rpt-h">${esc(o.h)}</li>`; der = o.h; }
      const on = st.ch[k].includes(o.v);
      h += `<li><label><input type="checkbox" data-ch="${k}" data-foc="ch-${k}-${esc(String(o.v))}" value="${esc(String(o.v))}"${on ? ' checked' : ''}> <span>${surligne(o.lib, q)}</span>${o.n != null ? `<span class="rpt-n">${o.n} ${pl(o.n, 'produit', 'produits')}</span>` : ''}</label></li>`;
    });
    if (!O.length) { h = `<li class="rpt-rien">${q ? 'Rien ne correspond à « ' + esc(q) + ' ».' : 'Rien à choisir.'}</li>`; }
    const pied = k === 's' ? '« Sans secteur » : les produits auxquels TF Buddy n’a pas donné de secteur.'
      : k === 'c' ? (st.ch.s.length ? 'Seules les catégories des secteurs choisis.' : 'Rangées par groupe.')
        : (st.ch.s.length || st.ch.c.length ? 'Seuls les produits des secteurs et des catégories choisis. ' : '') + `${st.ch.p.length} ${pl(st.ch.p.length, 'coché', 'cochés')}.`;
    return `<ul>${h}</ul><div class="rpt-pied">${pied}</div>`;
  }
  function casesDd(D, k) {
    const ouvert = st.dd === k, N = NOMS[k], on = st.ch[k].length > 0;
    const q = st.ddq.trim(), n = q ? options(D, k).filter(o => o.lib.toLowerCase().includes(q.toLowerCase())).length : 0;
    const pop = ouvert ? `<div class="rpt-pop" role="dialog" aria-label="${N[0]}"><input type="search" data-dd-q data-foc="dd-q" value="${esc(st.ddq)}" placeholder="Chercher ${k === 's' ? 'un secteur' : k === 'c' ? 'une catégorie' : 'un produit'}…" aria-label="Chercher">
      <div class="rpt-tout"><button type="button" class="linklike" data-act="dd-tout" data-v="${k}">${q ? `Cocher les ${n} ${pl(n, 'trouvé', 'trouvés')}` : 'Tout cocher'}</button><button type="button" class="linklike" data-act="dd-rien" data-v="${k}">Tout décocher</button></div>
      <div class="rpt-pop-l" data-dd-l>${listeDd(D, k)}</div></div>` : '';
    return `<span class="rpt-dd-w"><button type="button" class="rpt-dd${ouvert ? ' ouvert' : ''}" data-act="dd" data-v="${k}" aria-expanded="${ouvert}"><span>${N[0]} <span class="v${on ? ' on' : ''}">${esc(valeurDd(D, k))}</span></span><span class="fl" aria-hidden="true">▾</span></button>${pop}</span>`;
  }
  /** Les paramètres d'un fichier : la période, les choix (s'il y en a), jour par jour et les prix (pas pour le PDF). */
  function prmFichier(type, jourOk) {
    const P = { du: st.mdu, au: st.mau };
    if (choisi()) { P.choix = JSON.stringify(st.ch); }
    if (type !== 'marge-pdf') { P.jour = st.jour && jourOk ? '1' : '0'; P.prix = st.prix ? '1' : '0'; }
    return P;
  }
  /** La carte des choix : Choisir (trois listes), Période, Le fichier (deux cases, quatre boutons). */
  function carteChoix(D, n) {
    const max = (D && D.joursMax) || 62, jourOk = n <= max;
    const cb = (champ, on, lib, sub, off, titreCb) => `<label class="rpt-cb${off ? ' off' : ''}"${titreCb ? ` title="${esc(titreCb)}"` : ''}><input type="checkbox" data-champ="${champ}"${on ? ' checked' : ''}${off ? ' disabled' : ''}> ${lib}${sub ? ` <span class="sub">${sub}</span>` : ''}</label>`;
    const pourquoi = `Jour par jour : ${max} jours au plus, la période en a ${n}.`;
    const ch = D && D.produits ? `<div class="rpt-l"><span class="rpt-lab">Choisir</span>${casesDd(D, 's')}${casesDd(D, 'c')}${casesDd(D, 'p')}${choisi() ? '<button type="button" class="linklike rpt-eff" data-act="dd-effacer">Tout effacer</button>' : ''}</div>` : '';
    const b = (type, lib, titreDoc, prim) => btnF(type, prmFichier(type, jourOk), lib, titreDoc, prim);
    return `<section class="card rpt-choix">${ch}
      <div class="rpt-l"><span class="rpt-lab">Période</span><span class="cai-aide">Du ${esc(fJ(st.mdu))} au ${esc(fJ(st.mau))} · ${n} ${pl(n, 'jour', 'jours')}</span></div>
      <div class="rpt-l"><span class="rpt-lab">Le fichier</span>${cb('m-jour', st.jour && jourOk, 'Jour par jour', jourOk ? (st.jour ? 'chaque jour l’un sous l’autre' : '') : `${max} jours au plus`, !jourOk, jourOk ? '' : pourquoi)}${cb('m-prix', st.prix, 'Prix et marge', 'CA HT, coût, marge')}
        <span class="rpt-sep"></span>${b('marge-pdf', 'PDF', 'Ventes et marge')}${b('marge-a4', 'A4 en grand', 'Ventes, A4 en grand')}${b('marge-csv', 'CSV', 'Ventes et marge')}${b('marge-xlsx', 'Excel', 'Ventes et marge', true)}</div></section>`;
  }
  function pageMarge() {
    const [ok, e] = periodeOk(st.mdu, st.mau);
    const n = ok ? jours(st.mdu, st.mau) : 0;
    const outils = raccourcis('mdu', 'mau') + choixPeriode('mdu', 'mau');
    if (!ok) { return tete(outils) + `<div class="cai-vide card cai-ko">${esc(e)}</div>`; }
    const [D0, vide] = pret('g|' + st.mdu + '|' + st.mau, 'les ventes de la période');
    if (!D0) { return tete(outils) + carteChoix(null, n) + vide; }
    // Les choix filtrent et recomptent ici (18/12/2026) ; un serveur sans `produits` garde ses totaux.
    const D = D0.produits ? margeDe(D0.produits.filter(p => garde(p, st.ch))) : D0;
    const fic = carteChoix(D0, n);
    const R = D.resume;
    if (!R.n) { return tete(outils) + fic + `<div class="cai-vide card">${choisi() ? 'Aucune vente sur la période pour ces choix.' : 'Aucune vente sur la période.'}</div>`; }
    const kpi = (v, l, note, cls) => `<div class="kpi"><div class="kpi__value${cls ? ' ' + cls : ''}">${v}</div><div class="kpi__label">${l}</div>${note ? `<div class="kpi__note">${note}</div>` : ''}</div>`;
    const kpis = `<section class="card rpt-kpis"><div class="kpi-row">${kpi(fE(R.ca), 'CA HT')}
      ${kpi(fE(R.cout), 'Coût matière', R.nInconnu && R.cout != null ? `sur ${fE(R.caConnu)} de CA` : '')}${kpi(fE(R.marge), 'Marge')}${kpi(pc1(R.pct), 'Marge %')}
      ${kpi(fE(R.caInconnu), 'Coût inconnu', R.nInconnu ? `${pc1(R.partInconnu)} du CA · ${R.nInconnu} ${pl(R.nInconnu, 'produit', 'produits')}` : '', R.nInconnu ? 'cai-att' : '')}</div></section>`;
    const lignes = D.groupes.map(g => `<tr class="rpt-grp"><td>${esc(g.nom)}</td>${chiffresMarge(g.tot)}</tr>`
      + g.categories.map(c => `<tr><td class="rpt-cat">${esc(c.nom)}</td>${chiffresMarge(c.tot)}</tr>`).join('')).join('');
    const table = carte(`<table class="rpt-marge"><thead><tr><th>Groupe et catégorie</th><th class="num">Qté</th><th class="num">CA HT</th><th class="num">Coût</th><th class="num">Marge</th><th class="num">Marge %</th><th class="num" title="Le CA des produits dont TF Buddy ne connaît pas le coût">Coût inconnu</th></tr></thead><tbody>${lignes}</tbody></table>`);
    return tete(outils) + fic + kpis + table
      + `<p class="cai-aide rpt-note">Les choix valent pour l’écran et les quatre fichiers. « Jour par jour », « Prix et marge » et les jetés (les pertes encodées) : l’A4 en grand, le CSV et l’Excel ; le PDF reste la somme de la période. Coût, marge et marge % sur les seuls produits au coût connu ; « coût inconnu » : le CA des autres. Hors TVA.</p>`;
  }

  /* ── Objectifs ──────────────────────────────────────────────────────────────────────────────────────────────── */
  /** Une valeur dans son unité : %, € (2 décimales sous 1000 €), nombre (à `d` décimales : les articles par ticket, une). */
  const val = (v, u, d) => v == null ? '—' : u === 'pct' ? nf(v, 1) + ' %' : u === 'pts' ? nf(v, 1) + ' pt' : u === 'amount' ? (Math.abs(v) < 1000 ? fE(v) : nf(v, 0) + ' €') : nf(v, d || 0);
  function seuils(x) {
    if (!x.seuils) { return '<span class="cai-faible">aucun</span>'; }
    const s = x.bas ? '≤' : '≥';
    return `<span class="rpt-seuils">${x.seuils.map((v, i) => `<span class="${['cai-ok', 'cai-att', 'cai-att'][i]}">${s} ${val(v, x.unite)}</span>`).join('<span class="cai-faible"> · </span>')}</span>`;
  }
  const tendance = x => x.tendance === 'better' ? '<span class="cai-ok">mieux</span>' : x.tendance === 'worse' ? '<span class="cai-ko">moins bien</span>' : x.tendance === 'flat' ? '<span class="cai-faible">stable</span>' : '<span class="cai-faible">—</span>';
  function tableMesures(L) {
    const lignes = L.map(x => `<tr><td>${esc(x.nom)}<span class="sub">${x.bas ? 'plus bas, c’est mieux' : 'plus haut, c’est mieux'}</span></td>
      <td class="num rpt-real">${x.realise == null ? '<span class="cai-faible">—</span>' : `<span class="${NIV[x.niveau] || ''}">${val(x.realise, x.unite)}</span>`}</td>
      <td><span class="${NIV[x.niveau] || ''}">${esc(x.niveauTexte)}</span></td><td>${seuils(x)}</td>
      <td class="num">${val(x.avant, x.unite)}</td><td>${tendance(x)}</td><td>${esc(x.source || '—')}</td></tr>`).join('');
    return carte(`<table><thead><tr><th>Mesure</th><th class="num">Réalisé</th><th>Niveau</th><th>Seuils : atteint · moyen · faible</th><th class="num">Mois d’avant</th><th>Tendance</th><th>Fixé par</th></tr></thead><tbody>${lignes}</tbody></table>`);
  }
  function pageObjectifs() {
    const m = st.omois, P = { mois: m };
    const outils = choixMois('omois', m) + btnF('objectifs', P, 'PDF', 'Objectifs du mois') + btnF('objectifs-csv', P, 'CSV', 'Objectifs du mois');
    const [D, vide] = pret('o|' + m, 'les objectifs du mois');
    if (!D) { return tete(outils) + vide; }
    const M = D.mesures, n = D.resume;
    if (!M.length) { return tete(outils) + `<div class="cai-vide card">TF Buddy n’a pas d’objectif pour ${esc(fM(m))}.</div>`; }
    const parts = [[n.good, 'atteint', 'atteints', 'cai-ok'], [n.medium + n.medium_bad, 'moyen ou faible', 'moyens ou faibles', 'cai-att'], [n.bad, 'manqué', 'manqués', 'cai-ko'],
      [n.no_target, 'sans objectif', 'sans objectif', 'cai-faible'], [n.no_data, 'sans donnée', 'sans donnée', 'cai-faible']].filter(p => p[0] > 0);
    const enCours = m === AUJ().slice(0, 7);
    const res = resume(`${esc(fM(m).charAt(0).toUpperCase() + fM(m).slice(1))} : ${parts.map(p => `<span class="${p[3]}">${p[0]} ${pl(p[0], p[1], p[2])}</span>`).join(', ')}${enCours ? ' — le mois n’est pas fini : le réalisé est celui d’aujourd’hui.' : '.'}`);
    const mag = M.filter(x => x.groupe === 'magasin'), res2 = M.filter(x => x.groupe !== 'magasin');
    const note = `<p class="cai-aide rpt-note">Les objectifs se fixent dans TF Buddy, par le consultant ou le réseau (« Fixé par ») ; le magasin ne les change pas. L’« Objectif du jour » de l’Opérationnel est le budget du cockpit, pas la cible de chiffre d’affaires de TF Buddy. Le mois d’avant et la tendance sont ceux que TF Buddy calcule.</p>`;
    return tete(outils) + res
      + (mag.length ? titre('Ce qui dépend du magasin') + tableMesures(mag) : '')
      + (res2.length ? titre('Ce que le réseau fixe') + tableMesures(res2) : '') + note;
  }

  /* ── Efficacité (lot 4, confort 14) ───────────────────────────────────────────────────────────────────────── */
  const MOIS_MAX = 24;
  const nMois = (a, b) => (+b.slice(0, 4) - +a.slice(0, 4)) * 12 + (+b.slice(5, 7) - +a.slice(5, 7)) + 1;
  /** Deux mois : [ok, texte de l'erreur]. Contrôlés comme au serveur. */
  function moisOk(a, b) {
    if (!/^\d{4}-\d{2}$/.test(a || '') || !/^\d{4}-\d{2}$/.test(b || '')) { return [false, 'Choisissez deux mois.']; }
    if (a > b) { return [false, 'Le mois de début vient après celui de fin.']; }
    if (b > AUJ().slice(0, 7)) { return [false, 'La période ne peut pas finir dans le futur.']; }
    if (nMois(a, b) > MOIS_MAX) { return [false, `Une période d’au plus ${MOIS_MAX} mois.`]; }
    return [true, ''];
  }
  function periodesEff() {
    const m0 = AUJ().slice(0, 7), t = Math.floor((+m0.slice(5, 7) - 1) / 3) * 3 + 1;
    const l = [['Cette année', m0.slice(0, 4) + '-01', m0], ['Ce trimestre', m0.slice(0, 4) + '-' + String(t).padStart(2, '0'), m0], ['12 mois', moisDecale(m0, -11), m0]];
    // Pas deux raccourcis pour la même période (en décembre, « 12 mois » est « Cette année » ; en janvier, le trimestre aussi).
    return l.filter(([, a], i) => l.findIndex(([, b]) => b === a) === i);
  }
  const pc = (v, d) => v == null ? '<span class="cai-faible">—</span>' : nf(v, d == null ? 1 : d) + ' %';
  const dlt = v => v == null ? '<span class="cai-faible">—</span>' : `<span class="${v < 0 ? 'cai-ko' : ''}">${v > 0 ? '+' : v < 0 ? '−' : ''}${nf(Math.abs(v), 1)} %</span>`;
  const eur0 = v => v == null ? '—' : nf(v, 0) + ' €';

  /* ── Efficacité : le graphique d'une colonne (Sam, 05/12/2026 : variante B, 12 mois complets, la moyenne du réseau là où TF Buddy la donne) ───────────────────────────────
   * Un clic sur l'en-tête d'une colonne : les 12 derniers mois complets du magasin (le mois en cours n'est pas compté),
   * et la moyenne du réseau en gris (`/dashboard/rapports/reseau`, un mois par appel, `network_avg` de TF Buddy). Un mois
   * sans chiffre (pas de ventes, « — ») ou sans comparaison (moins de trois magasins) est un trou, jamais un zéro. Rien
   * n'est gardé au cockpit : les lectures restent dans la page (st.D), comme les autres onglets. */
  const MOISC = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const pcT = v => v == null ? '—' : nf(v, 1) + ' %';
  /** Les colonnes : [titre du graphique, la valeur d'un mois, la mesure du réseau (`insights`) ou null, le format]. */
  const GCOL = {
    tickets: ['Tickets', x => x.tickets, 'transactions_count', v => nf(v)],
    ca: ['CA TTC', x => x.ca, 'revenue', v => nf(v, 0) + ' €'],
    b2b: ['B2B', x => x.b2b, null, v => nf(v, 0) + ' €'],
    web: ['Webshop, commandes', x => x.webRetrait ? x.webRetrait.n + x.webLivraison.n : null, null, v => nf(v)],
    panier: ['Panier moyen', x => x.panier, 'avg_ticket', v => nf(v, 2) + ' €'],
    matiere: ['Matière', x => x.matiere, 'material_cost_pct', pcT],
    personnel: ['Personnel', x => x.personnel, 'employee_cost_pct', pcT],
    pertes: ['Pertes', x => x.pertes, 'waste_pct', pcT],
    net: ['Résultat', x => x.net, null, v => nf(v, 0) + ' €'],
  };
  /** Le nom d'une mesure dans la phrase « pas de moyenne du réseau pour … ». */
  const GNOM = { web: 'le webshop', b2b: 'le B2B', matiere: 'la matière', personnel: 'le personnel', pertes: 'les pertes', net: 'le résultat' };
  /** Les 12 mois complets avant celui-ci. */
  const gMois = () => { const m0 = AUJ().slice(0, 7); return [moisDecale(m0, -12), moisDecale(m0, -1)]; };
  function grapheLire() {
    const g = st.graphe; if (!g) { return; }
    const [du, au] = gMois();
    R.efficacite(du, au);
    if (GCOL[g][2]) { R.reseauMois(du, au); }
  }
  /** Le pas « rond » d'une échelle : 1, 2, 2,5 ou 5 × 10^n. */
  const gPas = e => { const p = Math.pow(10, Math.floor(Math.log10(e || 1))); return [1, 2, 2.5, 5, 10].map(x => x * p).find(x => e / x <= 1) || p * 10; };
  /** La courbe : le magasin (bordeaux, plein, des points) et le réseau (gris, tirets) ; un null coupe la ligne. */
  function grapheSvg(mois, moi, res, fmt) {
    // La largeur de l'écran, pour que le texte garde sa taille (au téléphone : l'initiale du mois).
    const W = Math.max(300, Math.min(720, (window.innerWidth || 720) - 64)), etroit = W < 480, H = etroit ? 210 : 236, gl = etroit ? 52 : 64, gr = 10, gt = 14, gb = 34, n = mois.length;
    const tous = moi.concat(res || []).filter(v => v != null);
    let lo = Math.min(...tous), hi = Math.max(...tous);
    if (lo === hi) { lo -= Math.abs(lo) * 0.1 || 1; hi += Math.abs(hi) * 0.1 || 1; }
    const pas = gPas((hi - lo) / 4); lo = Math.floor(lo / pas) * pas; hi = Math.ceil(hi / pas) * pas;
    if (lo < 0 && Math.min(...tous) >= 0) { lo = 0; }
    const x = i => gl + (W - gl - gr) * (i + 0.5) / n, y = v => gt + (H - gt - gb) * (1 - (v - lo) / (hi - lo || 1));
    let g = '';
    for (let v = lo; v <= hi + pas / 1e6; v += pas) { g += `<line x1="${gl}" x2="${W - gr}" y1="${y(v).toFixed(1)}" y2="${y(v).toFixed(1)}" class="rpt-g-gl"/><text x="${gl - 8}" y="${(y(v) + 4).toFixed(1)}" class="rpt-g-ax" text-anchor="end">${esc(fmt(Math.round(v * 1e6) / 1e6))}</text>`; }
    mois.forEach((m, i) => {
      const a = +m.slice(5, 7) === 1 || (i === 0 && !etroit);   // l'année sous janvier (et sous le premier mois, au bureau)
      g += `<text x="${x(i).toFixed(1)}" y="${H - 18}" class="rpt-g-ax" text-anchor="middle">${etroit ? MOISC[+m.slice(5, 7) - 1].charAt(0).toUpperCase() : MOISC[+m.slice(5, 7) - 1]}</text>${a ? `<text x="${x(i).toFixed(1)}" y="${H - 4}" class="rpt-g-ax rpt-g-an" text-anchor="middle">${m.slice(0, 4)}</text>` : ''}`;
    });
    const trace = (vals, cls, r) => {
      let s = '', seg = [];
      const fin = () => { if (seg.length > 1) { s += `<polyline points="${seg.join(' ')}" class="${cls}"/>`; } seg = []; };
      vals.forEach((v, i) => { if (v == null) { fin(); } else { seg.push(x(i).toFixed(1) + ',' + y(v).toFixed(1)); } }); fin();
      vals.forEach((v, i) => { if (v != null && (r || vals[i - 1] == null && vals[i + 1] == null)) { s += `<circle cx="${x(i).toFixed(1)}" cy="${y(v).toFixed(1)}" r="${r || 2.5}" class="${cls}-p"/>`; } });
      return s;
    };
    if (res) { g += trace(res, 'rpt-g-res', 0); }
    g += trace(moi, 'rpt-g-moi', 3.5);
    // Le survol : un mois, ses deux chiffres.
    mois.forEach((m, i) => { g += `<rect x="${(x(i) - (W - gl - gr) / n / 2).toFixed(1)}" y="${gt}" width="${((W - gl - gr) / n).toFixed(1)}" height="${H - gt - gb}" class="rpt-g-hit"><title>${esc(fM(m))} · votre magasin ${moi[i] == null ? '—' : esc(fmt(moi[i]))}${res ? ` · le réseau ${res[i] == null ? '—' : esc(fmt(res[i]))}` : ''}</title></rect>`; });
    return `<svg class="rpt-g-svg" viewBox="0 0 ${W} ${H}" width="100%" role="img" aria-label="les 12 derniers mois">${g}</svg>`;
  }
  function graphe() {
    const g = st.graphe; if (!g) { return ''; }
    const [nom, val, cle, fmt] = GCOL[g], [du, au] = gMois();
    const tete = `<div class="rpt-g-t"><h3>${esc(nom)}</h3><span class="rpt-g-per">${esc(MOISC[+du.slice(5, 7) - 1])} ${du.slice(0, 4)} → ${esc(MOISC[+au.slice(5, 7) - 1])} ${au.slice(0, 4)}</span>
      <button type="button" class="btn btn--ghost btn--sm rpt-g-x" data-act="graphe" data-v="" aria-label="Fermer">×</button></div>`;
    const [D, vide] = pret('e|' + du + '|' + au, 'des 12 derniers mois');
    let corps;
    if (!D) { corps = vide; } else {
      const mois = []; for (let m = du; m <= au; m = moisDecale(m, 1)) { mois.push(m); }
      const par = {}; D.mois.forEach(x => { par[x.mois] = x; });
      const moi = mois.map(m => { const x = par[m]; if (!x || x.vide) { return null; } const v = val(x); return v == null || !isFinite(v) ? null : +v; });
      const RM = cle ? st.D['rm|' + du + '|' + au] : null;
      const res = cle ? mois.map(m => { const r = RM && RM.mois ? RM.mois[m] : null; const v = r && r.moyennes ? r.moyennes[cle] : null; return v != null && isFinite(v) ? +v : null; }) : null;
      const attend = !!(cle && st.lit['rm|' + du + '|' + au]);
      const rien = res && !attend && res.every(v => v == null);
      if (moi.every(v => v == null) && (!res || res.every(v => v == null))) { corps = '<p class="cai-aide">Pas de chiffre sur ces 12 mois.</p>'; }
      else {
        corps = grapheSvg(mois, moi, res && !rien ? res : null, fmt)
          + `<div class="rpt-g-leg"><span><i class="rpt-g-lm"></i>Votre magasin</span>${res && !rien ? '<span><i class="rpt-g-lr"></i>Moyenne du réseau</span>' : ''}${attend ? '<span class="cai-faible">lecture du réseau…</span>' : ''}</div>`
          + (!cle ? `<p class="cai-aide rpt-g-n">TF Buddy ne donne pas de moyenne du réseau pour ${esc(GNOM[g])}.</p>` : rien ? `<p class="cai-aide rpt-g-n">TF Buddy ne donne pas de moyenne du réseau pour ${esc(GNOM[g] || nom)}${RM ? '' : ' (pas lue)'}.</p>` : '');
      }
    }
    // Variante B (Sam, 05/12/2026) : une fenêtre, là où l'on est ; le tableau reste derrière le voile.
    return `<div class="rpt-g-voile" data-act="graphe" data-v=""><div class="card rpt-g rpt-g-fen" data-act="g-rien" role="dialog" aria-modal="true" aria-label="${esc(nom)}, les 12 derniers mois">${tete}${corps}</div></div>`;
  }
  function pageEfficacite() {
    const [ok, e] = moisOk(st.edu, st.eau);
    const racc = `<span class="rpt-racc">${periodesEff().map(([l, a, b]) => `<button type="button" class="linklike${st.edu === a && st.eau === b ? ' rpt-on' : ''}" data-act="eper" data-du="${a}" data-au="${b}">${l}</button>`).join(' · ')}</span>`;
    const outils = racc + `<label class="field cai-champ">Du <input type="month" class="cai-date" data-champ="edu" value="${esc(st.edu)}" max="${AUJ().slice(0, 7)}"></label>`
      + `<label class="field cai-champ">au <input type="month" class="cai-date" data-champ="eau" value="${esc(st.eau)}" max="${AUJ().slice(0, 7)}"></label>`;
    if (!ok) { return tete(outils) + `<div class="cai-vide card cai-ko">${esc(e)}</div>`; }
    const [D, vide] = pret('e|' + st.edu + '|' + st.eau, 'les ventes mois par mois');
    if (!D) { return tete(outils) + vide; }
    const T = D.total, V = D.valorisation, nom = st.edu === st.eau ? fM(st.edu) : `${fM(st.edu)} → ${fM(st.eau)}`;
    if (!T.ca) { return tete(outils) + `<div class="cai-vide card">TF Buddy n’a pas de ventes pour ${esc(nom)}.</div>`; }
    // L'an dernier sans aucune vente (Halle a ouvert en 2026) : la colonne est masquée, une ligne le dit (05/12/2026).
    const an1 = D.n1Lu && D.n1Ventes === false, n1 = !an1;
    const anN1 = [st.edu, st.eau].map(m => String(+m.slice(0, 4) - 1)).filter((a, i, l) => l.indexOf(a) === i).join(' et ');
    const res = resume(`${esc(nom.charAt(0).toUpperCase() + nom.slice(1))} : ${eur0(T.ca)} TTC${T.n1Pct != null ? ` (${dlt(T.n1Pct)} face à l’an dernier${T.n1Mois > 1 ? ', sur ' + T.n1Mois + ' mois' : ''})` : ''}, ${nf(T.tickets)} tickets, panier ${fE(T.panier)}`
      + `${T.b2b ? `, B2B ${pc(T.b2b / T.ca * 100, 0)}` : ''}${T.matiere != null ? `, matière ${pc(T.matiere)}` : ''}${T.pertes != null ? `, pertes ${pc(T.pertes)}` : ''}${T.marge != null ? `, marge nette <span class="${T.marge < 0 ? 'cai-ko' : ''}">${pc(T.marge)}</span>` : ''}.`
      + (an1 ? ` Pas de ventes en ${anN1} à comparer.` : ''));
    const valo = V.ok ? (V.valeur > 0
      ? `<p class="cai-aide rpt-valo">Valeur estimée du magasin : ${eur0(V.valeur)} (CA annuel hors TVA ${eur0(V.caAnnuel)} × marge nette ${pc(V.marge)} × ${nf(V.multiple, 1)}, sur ${V.mois} mois complets) ; à ${nf(V.margeCible, 0)} % de marge : ${eur0(V.cible)}. La méthode du panel TF Buddy, une estimation.</p>`
      : `<p class="cai-aide rpt-valo">Valeur estimée du magasin : <span class="cai-ko">marge nette de ${pc(V.marge)}</span> sur ${V.mois} mois complets ; à ${nf(V.margeCible, 0)} % de marge, ${eur0(V.cible)}.</p>`)
      : `<p class="cai-aide rpt-valo">La valeur estimée du magasin demande ${esc(V.raison)}${V.mois ? ` (${V.mois} sur cette période)` : ''}.</p>`;
    const faible = t => `<span class="cai-faible">${t}</span>`;
    // Le webshop : ses commandes (`is_webshop` de TF Buddy, 05/12/2026), le montant en première ligne, comme ses voisines (B2B, CA, tickets), puis ce qu'il compte sur une ligne,
    // « 16 retraits · 2 livraisons », les livraisons seulement s'il y en a (Sam, 05/12/2026 : les montants alignés).
    const webDe = (r, l, ca) => r || l ? `${eur0(ca)}<span class="sub">${[r ? `${nf(r)} ${pl(r, 'retrait', 'retraits')}` : '', l ? `${nf(l)} ${pl(l, 'livraison', 'livraisons')}` : ''].filter(Boolean).join(' · ')}</span>` : faible('—');
    // La matière que le cockpit calcule (TF Buddy n'a pas tout le coût des recettes) : la part du CA sans coût, dessous.
    const matDe = x => x.matiere == null ? `<span class="cai-faible" title="Ni TF Buddy ni ses ventes par produit ne donnent le coût matière de ce mois.">—</span>`
      : x.matiereSource === 'cockpit' ? `<span title="Coût des recettes ÷ CA hors TVA des produits au coût connu (${nf(x.matiereCouvert, 0)} % du CA hors TVA).">${pc(x.matiere)}</span>${x.matiereSans >= 0.5 ? `<span class="sub">${nf(x.matiereSans, 0)} % sans coût</span>` : ''}` : pc(x.matiere);
    const perDe = x => x.pertesRien ? faible('rien déclaré') : x.pertes == null ? faible('—') : `${pc(x.pertes)}${x.pertesMontant != null ? `<span class="sub">${eur0(x.pertesMontant)}</span>` : ''}`;
    // Le résultat est celui de TF Buddy, ou « — » (Sam, 05/12/2026 : pas de résultat estimé par le cockpit).
    const netDe = x => x.net == null ? `<span class="cai-faible" title="TF Buddy ne donne pas le résultat de ce mois.">—</span>` : `<span class="${x.net < 0 ? 'cai-ko' : ''}">${eur0(x.net)}</span><span class="sub">${pc(x.marge)}</span>`;
    const lignes = D.mois.map(x => {
      const lib = `${esc(fM(x.mois))}${x.enCours ? '<span class="sub">en cours</span>' : ''}`;
      if (x.vide) { return `<tr class="cai-faible"><td>${lib}</td><td colspan="${n1 ? 10 : 9}">pas de ventes${x.n1 != null ? ` · l’an dernier ${eur0(x.n1)}` : ''}</td></tr>`; }
      const b2b = x.b2b ? `${eur0(x.b2b)}<span class="sub">${x.b2bClients} ${pl(x.b2bClients, 'client', 'clients')}</span>` : faible('—');
      return `<tr><td>${lib}</td><td class="num">${nf(x.tickets)}<span class="sub">${x.ticketsJour != null ? nf(x.ticketsJour, 0) + ' / jour' : ''}</span></td>
        <td class="num"><b>${eur0(x.ca)}</b><span class="sub">${x.mmPct != null ? dlt(x.mmPct) : ''}</span></td>
        ${n1 ? `<td class="num">${x.n1 != null ? eur0(x.n1) : faible('—')}<span class="sub">${dlt(x.n1Pct)}</span></td>` : ''}
        <td class="num">${b2b}</td><td class="num">${x.webRetrait ? webDe(x.webRetrait.n, x.webLivraison.n, x.webRetrait.ca + x.webLivraison.ca) : `<span class="cai-faible" title="Les commandes du webshop de ce mois n’ont pas pu être lues dans TF Buddy.">pas lu</span>`}</td>
        <td class="num">${fE(x.panier)}<span class="sub">${x.produitsTicket != null ? nf(x.produitsTicket, 1) + ' art.' : ''}</span></td>
        <td class="num">${matDe(x)}</td><td class="num">${pc(x.personnel)}</td><td class="num">${perDe(x)}</td><td class="num">${netDe(x)}</td></tr>`;
    }).join('');
    const tot = D.mois.filter(x => !x.vide).length > 1 ? `<tr class="cai-tot"><td>Total</td><td class="num">${nf(T.tickets)}</td><td class="num">${eur0(T.ca)}</td>${n1 ? `<td class="num">${dlt(T.n1Pct)}</td>` : ''}<td class="num">${T.b2b ? eur0(T.b2b) : '—'}</td>
      <td class="num">${T.webRetrait != null ? webDe(T.webRetrait, T.webLivraison, T.webCa) : ''}</td><td class="num">${fE(T.panier)}</td><td class="num">${T.matiere != null ? pc(T.matiere) : ''}</td><td class="num">${T.personnel != null ? pc(T.personnel) : ''}</td>
      <td class="num">${pc(T.pertes)}${T.pertesMontant != null ? `<span class="sub">${eur0(T.pertesMontant)}</span>` : ''}</td>
      <td class="num">${T.net == null ? '—' : `<span class="${T.net < 0 ? 'cai-ko' : ''}">${eur0(T.net)}</span><span class="sub">${pc(T.marge)}</span>`}</td></tr>` : '';
    // Un en-tête ouvre le graphique de sa colonne (les 12 derniers mois) ; un second clic le ferme.
    const gTh = (k, lib, t) => `<th class="num${st.graphe === k ? ' rpt-g-on' : ''}"${t ? ` title="${esc(t)}"` : ''}><button type="button" class="linklike rpt-g-col" data-act="graphe" data-v="${k}" aria-pressed="${st.graphe === k}">${lib}</button></th>`;
    const table = carte(`<table class="rpt-eff"><thead><tr><th>Mois</th>${gTh('tickets', 'Tickets')}${gTh('ca', 'CA TTC', 'Sous le CA : l’écart au mois d’avant')}${n1 ? '<th class="num">L’an dernier</th>' : ''}${gTh('b2b', 'B2B')}${gTh('web', 'Webshop', 'Commandes du webshop retirées au magasin et livrées')}
      ${gTh('panier', 'Panier')}${gTh('matiere', 'Matière')}${gTh('personnel', 'Personnel')}${gTh('pertes', 'Pertes')}${gTh('net', 'Résultat')}</tr></thead><tbody>${lignes}${tot}</tbody></table>`);
    // Ce que le cockpit calcule quand TF Buddy ne le donne pas : dit une fois, sous le tableau.
    const calc = D.mois.some(x => x.matiereSource === 'cockpit' || x.pertesSource === 'cockpit');
    const note = `<p class="cai-aide rpt-note">Le résumé mensuel de TF Buddy${n1 ? ', et le même mois un an plus tôt' : ''} ; sous le CA, l’écart au mois d’avant ; sous le panier, les articles par ticket. Matière en part du CA hors TVA, personnel et pertes en part du CA TTC. Le webshop : ses commandes dans TF Buddy, retirées ou livrées.`
      + (calc ? ' Quand TF Buddy ne les donne pas, le cockpit calcule la matière sur les produits au coût connu et les pertes au coût des recettes jetées.' : '')
      + ' Le résultat et la marge nette sont ceux de TF Buddy.'
      + ` La position face aux objectifs est dans l’onglet Objectifs.</p>`;
    return tete(outils) + res + valo + table + note + graphe();
  }

  /* ── Réseau (lot 4, confort 13) ─────────────────────────────────────────────────────────────────────────────── */
  function pageReseau() {
    const m = st.rmois, outils = choixMois('rmois', m);
    const [D, vide] = pret('r|' + m, 'la comparaison des magasins');
    if (!D) { return tete(outils) + vide; }
    if (D.insuffisant) { return tete(outils) + `<div class="cai-vide card">Pas assez de données pour ${esc(fM(m))} : TF Buddy compare à partir de trois magasins qui ont leurs chiffres.</div>`; }
    const M = D.mesures, moins = M.filter(x => x.moinsBien);
    const enCours = m === AUJ().slice(0, 7);
    const res = resume(`${esc(fM(m).charAt(0).toUpperCase() + fM(m).slice(1))}${D.magasins ? ` : ${D.magasins} magasins comparés par TF Buddy` : ''}. `
      + (moins.length ? `<span class="cai-ko">${moins.length} ${pl(moins.length, 'mesure', 'mesures')} moins bien que la moyenne</span> : ${moins.map(x => esc(x.nom.toLowerCase())).join(', ')}.` : 'Au moins aussi bien que la moyenne partout.')
      + (enCours ? ' Le mois n’est pas fini : les chiffres sont ceux d’aujourd’hui, pour tous.' : ''));
    // Un écart que l'écran arrondit à zéro (`ecartNul`, serveur) : sans signe, en gris, pas « moins bien » (audit, 13).
    const ec = x => x.ecart == null ? '<span class="cai-faible">—</span>'
      : `<span class="${x.moinsBien ? 'cai-ko' : x.ecartNul ? 'cai-faible' : ''}">${x.ecartNul ? '' : x.ecart > 0 ? '+' : x.ecart < 0 ? '−' : ''}${val(x.ecartNul ? 0 : Math.abs(x.ecart), x.unite === 'pct' ? 'pts' : x.unite, x.dec)}</span>${x.ecartPct != null && x.unite !== 'pct' ? `<span class="sub">${x.ecartPct > 0 ? '+' : x.ecartPct < 0 ? '−' : ''}${nf(Math.abs(x.ecartPct), 1)} %</span>` : ''}`;
    const lignes = M.map(x => `<tr><td>${esc(x.nom)}<span class="sub">${x.bas ? 'plus bas, c’est mieux' : 'plus haut, c’est mieux'}</span></td>
      <td class="num rpt-real">${val(x.moi, x.unite, x.dec)}</td><td class="num">${val(x.moyenne, x.unite, x.dec)}</td><td class="num">${val(x.leader, x.unite, x.dec)}</td>
      <td class="num">${x.rang != null ? `${x.rang}<span class="cai-faible"> sur ${x.sur != null ? x.sur : '—'}</span>` : '<span class="cai-faible">—</span>'}</td><td class="num">${ec(x)}</td></tr>`).join('');
    return tete(outils) + res + carte(`<table><thead><tr><th>Mesure</th><th class="num">Mon magasin</th><th class="num">Moyenne du réseau</th><th class="num">Le meilleur</th><th class="num">Rang</th><th class="num">Écart à la moyenne</th></tr></thead><tbody>${lignes}</tbody></table>`)
      + `<p class="cai-aide rpt-note">Les chiffres du réseau sont ceux que TF Buddy calcule ; les autres magasins ne sont pas nommés ici, seuls la moyenne et le meilleur chiffre sont montrés. Le rang : 1, le meilleur.</p>`;
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  let rend = false;
  function rendre() {
    if (!st.el || rend) { return; }
    rend = true;
    try {
      const actif = document.activeElement;
      const champ = actif && st.el.contains(actif) && actif.dataset && actif.dataset.champ ? actif.dataset.champ : null;
      const foc = actif && st.el.contains(actif) && actif.dataset && actif.dataset.foc ? actif.dataset.foc : null;   // une case des choix (18/12/2026)
      const ul = st.el.querySelector('.rpt-pop ul'), haut = ul ? ul.scrollTop : 0;
      const corps = st.onglet === 'mois' ? pageMois() : st.onglet === 'periode' ? pagePeriode() : st.onglet === 'marge' ? pageMarge() : st.onglet === 'objectifs' ? pageObjectifs()
        : st.onglet === 'efficacite' ? pageEfficacite() : st.onglet === 'reseau' ? pageReseau() : pageJour();
      const lecture = Object.keys(st.lit).length > 0;
      st.el.innerHTML = `<div class="cai rpt">${lecture ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>`;
      const re = champ ? st.el.querySelector(`[data-champ="${champ}"]`) : foc ? [...st.el.querySelectorAll('[data-foc]')].find(x => x.dataset.foc === foc) : null;
      if (re) { re.focus(); }
      const ul2 = st.el.querySelector('.rpt-pop ul'); if (ul2) { ul2.scrollTop = haut; }
    } finally { rend = false; }
    if (st.onChoix) { st.onChoix(choix()); }
  }
  /** Le jour ou le mois choisi dans l'onglet ouvert, pour l'adresse (décision 04 de l'audit du 04/12/2026,
   *  `docs/maquettes/decisions-audit/04-…`) : `rj` au Jour, `rm` au Mois, aux Objectifs et au Réseau ; rien s'il est celui
   *  d'aujourd'hui (un favori pris aujourd'hui reste sur aujourd'hui) ni pour Période, Ventes et marge, Efficacité. */
  function choix() {
    const a = AUJ(), m = st.onglet === 'mois' ? st.mois : st.onglet === 'objectifs' ? st.omois : st.onglet === 'reseau' ? st.rmois : null;
    return { rj: st.onglet === 'jour' && st.date && st.date !== a ? st.date : null, rm: m && m !== a.slice(0, 7) ? m : null };
  }
  function allerOnglet(o) {
    if (!ONGLETS.some(x => x[0] === o)) { return; }
    st.onglet = o; st.msg = null; st.graphe = null;
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    // Un clic hors de la liste ouverte la ferme (18/12/2026).
    if (st.dd && !ev.target.closest('.rpt-dd-w')) { st.dd = null; st.ddq = ''; if (!a || a.dataset.act !== 'dd') { rendre(); } }
    if (!a || !st.el.contains(a) || a.disabled) { return; }
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT') { return; }
    ev.preventDefault();
    const act = a.dataset.act, v = a.dataset.v;
    switch (act) {
      case 'onglet': allerOnglet(v); break;
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); break;
      case 'pas': { const d = decaler(st.date, +v); if (d <= AUJ()) { st.date = d; st.msg = null; rendre(); R.jour(d); } break; }
      case 'mpas': { const c = a.dataset.champ2, m = moisDecale(st[c], +v); if (m <= AUJ().slice(0, 7)) { st[c] = m; st.msg = null; st.tard = false; rendre(); charger(false); } break; }
      case 'racc': st[a.dataset.a] = a.dataset.du; st[a.dataset.b] = a.dataset.au; st.msg = null; rendre(); charger(false); break;
      case 'tard': st.tard = true; rendre(); break;
      case 'graphe': {
        st.graphe = a.dataset.v && a.dataset.v !== st.graphe ? a.dataset.v : null; rendre(); grapheLire();
        const x = st.graphe && st.el.querySelector('.rpt-g-x'); if (x && x.focus) { x.focus(); }
        break;
      }
      case 'g-rien': break;
      case 'eper': st.edu = a.dataset.du; st.eau = a.dataset.au; st.msg = null; rendre(); charger(false); break;
      // Vers Caisse › Corrections (lot 4, confort 15) : les corrections faites ce jour-là, ou une correction faite plus tard.
      case 'corr-jour': if (st.aller) { st.aller('caisse', { onglet: 'corrections', mois: st.date.slice(0, 7), jour: st.date }); } break;
      case 'corr-mois': if (st.aller) { st.aller('caisse', { onglet: 'corrections', mois: st.mois }); } break;
      case 'corr-tard': if (st.aller) { st.aller('caisse', { onglet: 'corrections', mois: st.mois, selon: 'vente', tard: true }); } break;
      case 'corr': if (st.aller) { st.aller('caisse', { onglet: 'corrections', mois: a.dataset.mois, correction: +a.dataset.id, numero: a.dataset.num || '' }); } break;
      // Les choix de Ventes et marge (18/12/2026) : ouvrir une liste, tout cocher (ce que la recherche trouve), tout décocher.
      case 'dd': st.dd = st.dd === v ? null : v; st.ddq = ''; rendre(); { const q = st.dd && st.el.querySelector('[data-dd-q]'); if (q) { q.focus(); } } break;
      case 'dd-tout': case 'dd-rien': {
        const D = st.D['g|' + st.mdu + '|' + st.mau]; if (!D || !D.produits) { break; }
        const q = st.ddq.trim().toLowerCase(), O = options(D, v).filter(o => !q || o.lib.toLowerCase().includes(q)).map(o => o.v);
        st.ch[v] = act === 'dd-rien' ? (q ? st.ch[v].filter(x => !O.includes(x)) : []) : [...new Set(st.ch[v].concat(O))];
        elaguer(D); rendre(); break;
      }
      case 'dd-effacer': st.ch = { s: [], c: [], p: [] }; st.dd = null; rendre(); break;
      case 'fichier': { let prm = {}; try { prm = JSON.parse(a.dataset.prm || '{}'); } catch (e) { prm = {}; } fichier(a.dataset.type, prm, a.dataset.titre || 'Rapport'); break; }
    }
  }
  /** La recherche d'une liste : seule la liste se redessine (la frappe reste). */
  function cherche(ev) {
    const t = ev.target;
    if (!t.matches || !t.matches('[data-dd-q]') || !st.dd) { return; }
    st.ddq = t.value;
    const D = st.D['g|' + st.mdu + '|' + st.mau], l = st.el.querySelector('[data-dd-l]');
    if (D && D.produits && l) { l.innerHTML = listeDd(D, st.dd); }
    const b = st.el.querySelector('[data-act="dd-tout"]'), q = st.ddq.trim(), n = q && D ? options(D, st.dd).filter(o => o.lib.toLowerCase().includes(q.toLowerCase())).length : 0;
    if (b) { b.textContent = q ? `Cocher les ${n} ${pl(n, 'trouvé', 'trouvés')}` : 'Tout cocher'; }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ;
    // Une case d'une liste des choix (18/12/2026).
    if (t.dataset && t.dataset.ch && ev.type === 'change') {
      const k = t.dataset.ch, v = k === 'p' ? +t.value : t.value, D = st.D['g|' + st.mdu + '|' + st.mau];
      st.ch[k] = t.checked ? [...new Set(st.ch[k].concat([v]))] : st.ch[k].filter(x => x !== v);
      if (D && D.produits) { elaguer(D); }
      rendre(); return;
    }
    if (c === 'm-jour' || c === 'm-prix') { st[c === 'm-jour' ? 'jour' : 'prix'] = t.checked; rendre(); return; }
    if (!c || ev.type !== 'change') { return; }
    const val = t.value;
    // Un jour ou un mois futur (ou illisible) : le champ revient à celui qu'on montre, et un message le dit, sans
    // redessiner la page (05/12/2026, audit complet, part 3, B7).
    const refuse = (montre, texte) => {
      t.value = montre || '';
      st.msg = { err: texte };
      const h = message(), m = st.el.querySelector('.cai-msg');
      if (m) { m.outerHTML = h; } else { const box = st.el.querySelector('.cai.rpt'); if (box) { box.insertAdjacentHTML('afterbegin', h); } }
    };
    if ((c === 'date' || c === 'mois' || c === 'omois' || c === 'rmois') && val === st[c]) { return; }   // le champ remis : rien ne change
    if (c === 'date') { if (/^\d{4}-\d{2}-\d{2}$/.test(val) && val <= AUJ()) { st.date = val; st.msg = null; rendre(); R.jour(val); } else { refuse(st.date, val > AUJ() ? 'pas de rapport pour un jour futur : le jour montré reste le ' + fJ(st.date) + '.' : 'date illisible : le jour montré reste le ' + fJ(st.date) + '.'); } return; }
    if (c === 'edu' || c === 'eau') { if (/^\d{4}-\d{2}$/.test(val)) { st[c] = val; st.msg = null; rendre(); charger(false); } return; }
    if (c === 'mois' || c === 'omois' || c === 'rmois') { if (/^\d{4}-\d{2}$/.test(val) && val <= AUJ().slice(0, 7)) { st[c] = val; st.msg = null; st.tard = false; rendre(); charger(false); } else { refuse(st[c], (val > AUJ().slice(0, 7) ? 'pas de rapport pour un mois futur' : 'mois illisible') + ' : le mois montré reste ' + fM(st[c]) + '.'); } return; }
    if (['du', 'au', 'mdu', 'mau'].includes(c)) { if (/^\d{4}-\d{2}-\d{2}$/.test(val)) { st[c] = val; st.msg = null; rendre(); charger(false); } }
  }

  window.DashRapports = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onOnglet = o.onOnglet || st.onOnglet; st.aller = o.aller || st.aller; st.onChoix = o.onChoix || st.onChoix;
      const neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        const a = AUJ();
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, tele: {}, tard: false, ch: { s: [], c: [], p: [] }, jour: false, prix: true, dd: null, ddq: '',
          date: a, mois: a.slice(0, 7), du: a.slice(0, 7) + '-01', au: a, mdu: a.slice(0, 7) + '-01', mau: a, omois: a.slice(0, 7),
          rmois: a.slice(0, 7), edu: a.slice(0, 4) + '-01', eau: a.slice(0, 7) });
        st.el = document.createElement('div'); st.el.className = 'rpt-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('change', saisie); st.el.addEventListener('input', cherche);
        if (document.addEventListener) {
          document.addEventListener('keydown', e => {
            if (e.key !== 'Escape' || !st.el.isConnected) { return; }
            if (st.dd) { const k = st.dd; st.dd = null; st.ddq = ''; rendre(); const b = st.el.querySelector(`[data-act="dd"][data-v="${k}"]`); if (b) { b.focus(); } return; }
            if (st.graphe) { st.graphe = null; rendre(); }
          });
          // Un clic ailleurs dans la page (hors du module) ferme la liste ouverte ; un bouton redessiné par le clic (détaché) ne compte pas.
          document.addEventListener('click', e => { if (st.dd && st.el.isConnected && e.target.isConnected && !st.el.contains(e.target)) { st.dd = null; st.ddq = ''; rendre(); } });
        }
      }
      const L = ONGLETS.map(x => x[0]);
      const onglet = o.intention && L.includes(o.intention.onglet) ? o.intention.onglet : L.includes(o.onglet) ? o.onglet : (L.includes(st.onglet) ? st.onglet : 'jour');
      if (onglet !== st.onglet) { st.msg = null; }
      st.onglet = onglet;
      // Un jour ou un mois à venir est ignoré, comme dans le champ (une adresse `rj` / `rm` écrite à la main, décision 04).
      if (o.intention && o.intention.date && /^\d{4}-\d{2}-\d{2}$/.test(o.intention.date) && o.intention.date <= AUJ()) { st.date = o.intention.date; }
      if (o.intention && o.intention.mois && /^\d{4}-\d{2}$/.test(o.intention.mois) && o.intention.mois <= AUJ().slice(0, 7)) { st.mois = o.intention.mois; st.omois = o.intention.mois; st.rmois = o.intention.mois; }
      if (st.onOnglet) { st.onOnglet(onglet); }
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; rendre(); charger(true); } },
    onglets: () => ONGLETS.map(x => x[0]),
  };
})();
