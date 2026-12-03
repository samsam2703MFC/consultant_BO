/* Dashboard magasin › Les chiffres › Rapports (03/12/2026, module 7 du transfert de TF Buddy ; Sam : « fais tout »). Le
 * menu « Analyses et rapports » du panel TF Buddy, en cinq onglets :
 *   - JOUR : le résumé des corrections du jour (avant, créées, annulées, effet net, après ; brut, TVA, net) et par mode
 *     de remboursement ; le rapport du jour (PDF au nouveau format, l'ancien à côté), les ventes et le flux de caisse (CSV) ;
 *   - MOIS : le même résumé pour le mois, les corrections faites plus tard sur les ventes de ce mois, les factures
 *     reportées sur un autre mois (sortantes, entrantes, chacune son PDF) ; le rapport du mois, ses CSV ;
 *   - PÉRIODE : du… au…, le flux de caisse et sa répartition (CSV) ;
 *   - VENTES ET MARGE : du… au…, le PDF et le CSV de TF Buddy ;
 *   - OBJECTIFS : les mesures du mois (ce qui dépend du magasin, ce que le réseau fixe), le réalisé, les trois seuils, le
 *     niveau, le mois d'avant et la tendance ; le PDF (composé) et le CSV. Le magasin ne les change pas.
 * Rien ne s'écrit ; rien au rail ; rien au téléphone. Tout se lit dans TF Buddy (panel/src/rapports_tfb.php :
 * GET /dashboard/rapports/{jour, mois, objectifs}, GET /dashboard/rapports/document?type=…). Les rapports de ventes
 * s'ouvrent sans le compte du magasin ; les objectifs le demandent (tfb-magasin.js). Les classes de mise en page sont
 * celles de la Caisse (caisse.css, .cai-*), plus rapports.css (.rpt-*). Sobre : pas de badge, la couleur du texte dit
 * l'état (vert atteint, ocre moyen ou faible, bordeaux manqué, gris sans objectif).
 *
 * `window.DashRapports.racine(shop, {apiBase, onglet, onOnglet})` rend l'élément du module, gardé d'un rendu à l'autre ;
 * `relire()` relit l'onglet ouvert.
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = n => n == null ? '—' : nf(n, 2) + ' €';
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const fDA = s => s ? fD(s) + '/' + String(s).slice(0, 4) : '—';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const fM = m => /^\d{4}-\d{2}$/.test(m || '') ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : '—';
  const fJ = d => /^\d{4}-\d{2}-\d{2}$/.test(d || '') ? JOURS[new Date(d + 'T12:00:00').getDay()] + ' ' + (+d.slice(8, 10)) + ' ' + MOIS[+d.slice(5, 7) - 1] + ' ' + d.slice(0, 4) : '—';
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const AUJ = () => ymd(new Date());
  const decaler = (d, n) => { const x = new Date(d + 'T12:00:00'); x.setDate(x.getDate() + n); return ymd(x); };
  const moisDecale = (m, n) => { const x = new Date(m + '-15T12:00:00'); x.setMonth(x.getMonth() + n); return ymd(x).slice(0, 7); };
  const jours = (du, au) => Math.round((new Date(au + 'T12:00:00') - new Date(du + 'T12:00:00')) / 86400000) + 1;
  const pl = (n, un, plusieurs) => Math.abs(n) > 1 ? plusieurs : un;
  const JOURS_MAX = 366;
  const ONGLETS = [['jour', 'Jour'], ['mois', 'Mois'], ['periode', 'Période'], ['marge', 'Ventes et marge'], ['objectifs', 'Objectifs']];
  const CSV = ['jour-csv', 'jour-caisse', 'mois-csv', 'mois-caisse', 'periode-caisse', 'periode-eclate', 'marge-csv', 'objectifs-csv'];
  const NIV = { good: 'cai-ok', medium: 'cai-att', medium_bad: 'cai-att', bad: 'cai-ko', no_target: 'cai-faible', no_data: 'cai-faible' };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'jour', onOnglet: null,
    D: {}, err: {}, lit: {}, msg: null, tele: {}, date: null, mois: null, du: null, au: null, mdu: null, mau: null, omois: null, tard: false };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  const json = r => r.json().catch(() => ({})).then(j => { if (!r.ok) { const e = new Error(j.error || j.texte || ('erreur ' + r.status)); e.code = r.status; e.corps = j; throw e; } return j; });
  const tfb = () => window.DashTfb ? window.DashTfb.entetes(st.shop, st.api) : Promise.resolve({});
  function vuExpire(d) { if (d && d.magasinExpire && window.DashTfb) { window.DashTfb.oublier(st.shop); } return d; }
  const get = (p, prm) => tfb().then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json).then(vuExpire);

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
  };
  function charger(force) {
    if (st.onglet === 'jour') { return R.jour(st.date, force); }
    if (st.onglet === 'mois') { return R.mois(st.mois, force); }
    if (st.onglet === 'objectifs') { return R.objectifs(st.omois, force); }
    return Promise.resolve();
  }

  /** Un fichier : le PDF dans l'aperçu commun (doc.js) ; le CSV se télécharge. */
  function fichier(type, prm, titre) {
    const url = st.api + '/dashboard/rapports/document?' + new URLSearchParams(Object.assign({ shop: st.shop, type }, prm)).toString();
    const err = m => { st.msg = { err: m }; rendre(); };
    st.msg = null;
    if (!CSV.includes(type)) {
      if (!window.DashDoc) { err('L’aperçu des documents n’a pas été chargé.'); return; }
      window.DashDoc.ouvrir({ url, entetes: tfb, titre, original: false, err });
      return;
    }
    if (st.tele[type]) { return; }
    st.tele[type] = true; rendre();
    tfb().then(h => fetch(url, { headers: h, credentials: 'same-origin' })).then(r => {
      if (!r.ok) { return r.json().catch(() => ({})).then(j => { throw new Error(j.error || ('erreur ' + r.status)); }); }
      return r.blob().then(b => {
        const nom = window.DashDoc && window.DashDoc._nomDe ? window.DashDoc._nomDe(r, titre, b.type) : titre + '.csv';
        const u = URL.createObjectURL(b), a = document.createElement('a');
        a.href = u; a.download = nom; document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(u), 60000);
        st.msg = { texte: nom + ' téléchargé.' };
      });
    }).catch(e => { st.msg = { err: e.message }; }).finally(() => { delete st.tele[type]; rendre(); });
  }

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────────────────────── */
  const carte = (h, cls) => `<section class="card table-card cai-carte${cls ? ' ' + cls : ''}"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="cai-res">${h}</p>`;
  const attente = t => `<div class="cai-vide card">${esc(t)}</div>`;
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
    const connecter = D && D.refus && window.DashTfb ? `<button type="button" class="btn btn--primary" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>` : '';
    return `<section class="card cai-refus"><p>${esc(texte.charAt(0).toUpperCase() + texte.slice(1))}</p><div class="cai-acts">${connecter}<button type="button" class="btn" data-act="relire">Relire</button></div>
      ${connecter ? '<p class="cai-aide">Les rapports de ventes, eux, s’ouvrent sans ce compte. Les objectifs se fixent dans TF Buddy par le consultant ou le réseau.</p>' : ''}</section>`;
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
  const sg = (v, cls) => v == null ? '<span class="cai-faible">—</span>' : (Math.abs(v) < 0.005 ? `<span class="cai-faible">${fE(0)}</span>` : `<span class="${cls || ''}">${v > 0 && cls ? '+ ' : ''}${fE(v)}</span>`);
  /** Le résumé des corrections : avant, créées, annulées, effet net, après ; brut, TVA, net. */
  function tableCorrections(C) {
    const L = [['avant', 'Ventes avant corrections', ''], ['creees', `Corrections créées <span class="sub">${C.nCreees} ${pl(C.nCreees, 'correction', 'corrections')}</span>`, 'cai-ko'],
      ['annulees', `Corrections annulées <span class="sub">${C.nAnnulees} ${pl(C.nAnnulees, 'annulation', 'annulations')}</span>`, 'cai-ok'], ['effet', 'Effet net des corrections', 'cai-ko'], ['apres', 'Ventes après corrections', '']];
    const lignes = L.map(([k, lib, cls]) => {
      const x = C[k] || {}, tot = k === 'apres';
      const c = k === 'effet' ? ((x.brut || 0) > 0 ? 'cai-ok' : 'cai-ko') : cls;
      return `<tr class="${tot ? 'cai-tot' : ''}"><td>${lib}</td>${['brut', 'tva', 'net'].map(f => `<td class="num">${cls || k === 'effet' ? sg(x[f], c) : fE(x[f])}</td>`).join('')}</tr>`;
    }).join('');
    return carte(`<table><thead><tr><th>Corrections</th><th class="num">Brut</th><th class="num">TVA</th><th class="num">Net</th></tr></thead><tbody>${lignes}</tbody></table>`);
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
    return resume(`${quand.charAt(0).toUpperCase() + quand.slice(1)} : <b>${fE((C.apres || {}).brut)}</b> de ventes après corrections (brut, TVA comprise). `
      + (C.nCreees || C.nAnnulees ? `${C.nCreees} ${pl(C.nCreees, 'correction', 'corrections')}${C.nAnnulees ? `, ${C.nAnnulees} ${pl(C.nAnnulees, 'annulée', 'annulées')}` : ''} : <b>${e > 0 ? '+ ' : ''}${fE(e)}</b> sur les ventes de la caisse.` : 'Aucune correction.'));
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
    return tete(choixJour()) + phrase(C, 'le ' + nom) + fic + (C ? `<div class="rpt-2"><div>${tableCorrections(C)}</div><div class="cai-col">${titre('Par mode de remboursement')}${tableModes(C)}</div></div>` : '');
  }

  /* ── Mois ───────────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageMois() {
    const m = st.mois, P = { mois: m }, nom = fM(m);
    const fic = fichiers('Les rapports de TF Buddy, tels quels. Le flux de caisse du mois s’ajoute à ceux du panel.',
      btnF('mois-pdf', P, 'Rapport du mois (PDF)', 'Rapport du mois', true) + btnF('mois-csv', P, 'Ventes (CSV)', 'Ventes du mois') + btnF('mois-caisse', P, 'Flux de caisse (CSV)', 'Flux de caisse du mois')
      + lienF('mois-pdf-ancien', P, 'ancien format', 'Rapport du mois, ancien format'));
    const [D, vide] = pret('m|' + m, 'le résumé du mois');
    if (!D) { return tete(choixMois('mois', m)) + fic + vide; }
    const C = D.corrections;
    const haut = C ? `<div class="rpt-2"><div>${tableCorrections(C)}</div><div class="cai-col">${titre('Par mode de remboursement')}${tableModes(C)}</div></div>` : '';
    return tete(choixMois('mois', m)) + phrase(C, nom) + fic + haut + blocTard(D.tard, nom) + blocReports(D.reports, m);
  }
  /** Les corrections faites plus tard (après la fin du jour de la vente) sur les ventes de ce mois. */
  function blocTard(T, nom) {
    if (!T) { return titre('Corrections faites plus tard') + attente('TF Buddy ne rend pas les corrections faites plus tard sur ce mois.'); }
    const sous = T.n ? `${T.n} ${pl(T.n, 'correction', 'corrections')} : ${sg(T.creees, 'cai-ko')} créées, ${sg(T.annulees, 'cai-ok')} annulées, effet net ${sg(T.effet, T.effet > 0 ? 'cai-ok' : 'cai-ko')}` : '';
    if (!T.lignes.length) { return titre('Corrections faites plus tard', sous) + `<div class="cai-vide card">Aucune vente de ${esc(nom)} n’a été corrigée après coup.</div>`; }
    const voir = st.tard ? T.lignes : T.lignes.slice(0, 8);
    const lignes = voir.map(x => `<tr><td>${esc(x.numero)}${x.ticket ? `<span class="sub">ticket ${esc(x.ticket)}</span>` : ''}</td><td>${fDA(x.vente)}</td><td>${fDA(x.correction)}${x.annulation ? `<span class="sub cai-ok">annulée le ${fDA(x.annulation)}</span>` : ''}</td>
      <td class="num">${sg(x.creee, 'cai-ko')}</td><td class="num">${sg(x.annulee, 'cai-ok')}</td><td class="num">${sg(x.effet, x.effet > 0 ? 'cai-ok' : 'cai-ko')}</td></tr>`).join('');
    const plus = T.lignes.length > voir.length ? `<tr><td colspan="6" class="cai-plus"><button type="button" class="linklike" data-act="tard">Voir les ${T.lignes.length} corrections</button></td></tr>` : '';
    return titre('Corrections faites plus tard', sous + ' · elles changent les chiffres du mois après sa clôture')
      + carte(`<table><thead><tr><th>Correction</th><th>Vente du</th><th>Corrigée le</th><th class="num">Créée</th><th class="num">Annulée</th><th class="num">Effet net</th></tr></thead><tbody>${lignes}${plus}</tbody></table>`);
  }
  /** Les factures reportées : établies sur un autre mois que celui de leurs ventes. */
  function blocReports(P, m) {
    if (!P) { return titre('Factures reportées') + attente('TF Buddy ne rend pas les factures reportées de ce mois.'); }
    const sens = (L, lib, type, vide, dir) => {
      const tot = L.reduce((s, x) => s + x.brut, 0);
      const corps = L.length ? `<table class="cai-mini"><thead><tr><th>Facture</th><th>Client</th><th>${dir}</th><th class="num">Brut</th></tr></thead><tbody>${L.map(x => `<tr><td>${esc(x.facture)}</td><td>${esc(x.client || '—')}</td><td>${esc(fM(type === 'reports-sortantes' ? x.vers : x.de))}</td><td class="num">${fE(x.brut)}</td></tr>`).join('')}</tbody></table>`
        : `<p class="cai-aide">${vide}</p>`;
      return `<section class="card rpt-sens"><div class="rpt-sens-t"><span>${lib}${L.length ? ` <span class="cai-aide">${L.length} ${pl(L.length, 'facture', 'factures')} · ${fE(tot)}</span>` : ''}</span>${L.length ? lienF(type, { mois: m }, 'PDF', lib) : ''}</div>${corps}</section>`;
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
  function pageMarge() {
    const [ok, e] = periodeOk(st.mdu, st.mau), P = { du: st.mdu, au: st.mau };
    const n = ok ? jours(st.mdu, st.mau) : 0;
    const corps = `<section class="card cai-form rpt-form">
      <div class="rpt-ligne"><p class="cai-lab">Ventes et marge d’une période</p>${raccourcis('mdu', 'mau')}</div>
      <p class="cai-rem">Du ${esc(fJ(st.mdu))} au ${esc(fJ(st.mau))}${ok ? ` · ${n} ${pl(n, 'jour', 'jours')}` : ''}.</p>
      ${ok ? '' : `<p class="cai-aide cai-ko">${esc(e)}</p>`}
      <div class="cai-acts rpt-acts">${ok ? btnF('marge-pdf', P, 'Ventes et marge (PDF)', 'Ventes et marge', true) + btnF('marge-csv', P, 'Ventes et marge (CSV)', 'Ventes et marge') : ''}</div>
      <p class="cai-aide">Le rapport « Marge dans la plage de dates » de TF Buddy : ce qui s’est vendu sur la période, et la marge que TF Buddy en calcule avec les coûts de ses fiches produits (Vendre › Produits › Tarifs). Une longue période prend du temps à TF Buddy.</p></section>`;
    return tete(choixPeriode('mdu', 'mau')) + corps;
  }

  /* ── Objectifs ──────────────────────────────────────────────────────────────────────────────────────────────── */
  /** Une valeur dans son unité : %, € (2 décimales sous 1000 €), nombre. */
  const val = (v, u) => v == null ? '—' : u === 'pct' ? nf(v, 1) + ' %' : u === 'amount' ? (Math.abs(v) < 1000 ? fE(v) : nf(v, 0) + ' €') : nf(v, 0);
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
    const note = `<p class="cai-aide rpt-note">Les objectifs se fixent dans TF Buddy, par le consultant ou le réseau (« Fixé par ») ; le magasin ne les change pas. Le chiffre d’affaires « atteint » est l’objectif du mois de tout le dashboard : l’« Objectif du jour » en est la part du jour (le profil des jours) ; sans objectif ici, c’est le budget du cockpit. Les coachs suivent leurs propres cibles (food cost, personnel, clients scannés…), pas ce chiffre. Le mois d’avant et la tendance sont ceux que TF Buddy calcule.</p>`;
    return tete(outils) + res
      + (mag.length ? titre('Ce qui dépend du magasin') + tableMesures(mag) : '')
      + (res2.length ? titre('Ce que le réseau fixe') + tableMesures(res2) : '') + note;
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  let rend = false;
  function rendre() {
    if (!st.el || rend) { return; }
    rend = true;
    try {
      const actif = document.activeElement;
      const champ = actif && st.el.contains(actif) && actif.dataset && actif.dataset.champ ? actif.dataset.champ : null;
      const corps = st.onglet === 'mois' ? pageMois() : st.onglet === 'periode' ? pagePeriode() : st.onglet === 'marge' ? pageMarge() : st.onglet === 'objectifs' ? pageObjectifs() : pageJour();
      const lecture = Object.keys(st.lit).length > 0;
      st.el.innerHTML = `<div class="cai rpt">${lecture ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>`;
      const re = champ ? st.el.querySelector(`[data-champ="${champ}"]`) : null;
      if (re) { re.focus(); }
    } finally { rend = false; }
  }
  function allerOnglet(o) {
    if (!ONGLETS.some(x => x[0] === o)) { return; }
    st.onglet = o; st.msg = null;
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a) || a.disabled) { return; }
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT') { return; }
    ev.preventDefault();
    const act = a.dataset.act, v = a.dataset.v;
    switch (act) {
      case 'onglet': allerOnglet(v); break;
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': if (window.DashTfb) { window.DashTfb.ouvrir(st.shop, st.api, () => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); } break;
      case 'pas': { const d = decaler(st.date, +v); if (d <= AUJ()) { st.date = d; st.msg = null; rendre(); R.jour(d); } break; }
      case 'mpas': { const c = a.dataset.champ2, m = moisDecale(st[c], +v); if (m <= AUJ().slice(0, 7)) { st[c] = m; st.msg = null; st.tard = false; rendre(); charger(false); } break; }
      case 'racc': st[a.dataset.a] = a.dataset.du; st[a.dataset.b] = a.dataset.au; st.msg = null; rendre(); break;
      case 'tard': st.tard = true; rendre(); break;
      case 'fichier': { let prm = {}; try { prm = JSON.parse(a.dataset.prm || '{}'); } catch (e) { prm = {}; } fichier(a.dataset.type, prm, a.dataset.titre || 'Rapport'); break; }
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ;
    if (!c || ev.type !== 'change') { return; }
    const val = t.value;
    if (c === 'date') { if (/^\d{4}-\d{2}-\d{2}$/.test(val) && val <= AUJ()) { st.date = val; st.msg = null; rendre(); R.jour(val); } return; }
    if (c === 'mois' || c === 'omois') { if (/^\d{4}-\d{2}$/.test(val) && val <= AUJ().slice(0, 7)) { st[c] = val; st.msg = null; st.tard = false; rendre(); charger(false); } return; }
    if (['du', 'au', 'mdu', 'mau'].includes(c)) { if (/^\d{4}-\d{2}-\d{2}$/.test(val)) { st[c] = val; st.msg = null; rendre(); } }
  }

  window.DashRapports = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onOnglet = o.onOnglet || st.onOnglet;
      const neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        const a = AUJ();
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, tele: {}, tard: false,
          date: a, mois: a.slice(0, 7), du: a.slice(0, 7) + '-01', au: a, mdu: a.slice(0, 7) + '-01', mau: a, omois: a.slice(0, 7) });
        st.el = document.createElement('div'); st.el.className = 'rpt-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('change', saisie);
      }
      const L = ONGLETS.map(x => x[0]);
      const onglet = o.intention && L.includes(o.intention.onglet) ? o.intention.onglet : L.includes(o.onglet) ? o.onglet : (L.includes(st.onglet) ? st.onglet : 'jour');
      if (onglet !== st.onglet) { st.msg = null; }
      st.onglet = onglet;
      if (o.intention && o.intention.date && /^\d{4}-\d{2}-\d{2}$/.test(o.intention.date)) { st.date = o.intention.date; }
      if (o.intention && o.intention.mois && /^\d{4}-\d{2}$/.test(o.intention.mois)) { st.mois = o.intention.mois; st.omois = o.intention.mois; }
      if (st.onOnglet) { st.onOnglet(onglet); }
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; rendre(); charger(true); } },
    onglets: () => ONGLETS.map(x => x[0]),
  };
})();
