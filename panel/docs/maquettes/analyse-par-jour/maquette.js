/* Maquette « L'analyse par jour et tous les produits » (04/12/2026) : posée par capturer.cjs sur le vrai écran
 * Vendre › Analyse (analyse.js), avec la fausse API des vidéos (panel/tools/videos/mocks, données FICTIVES du « Magasin
 * démo », horloge au jeudi 19/11/2026). Rien n'est écrit. Les lectures sont celles qui existent déjà :
 *   /dashboard/analyse/periode?du=&au=&prec=   les ventes de chaque produit (sa famille, sa catégorie, son prix, son coût
 *                                               de recette), JOUR PAR JOUR jusqu'à 31 jours (daDecoupe), lues dans TF Buddy
 *                                               (product-category-groups, products/available)
 *   /ventes/stats?vue=jour&date=               les tickets du jour (le panier moyen)
 * Demandes de Sam (04/12/2026) : « l'historique par jour et non par période avec détail vente produits », puis « une vue
 * complète des produits par catégories, CA et marge, food cost… avec export en PDF ». D'où :
 *   A  « Jour » dans le choix de la période (‹ › d'un jour à l'autre, la frise des 14 derniers jours), sur la vue
 *      « Tous les produits » ;
 *   C  la vue « Tous les produits » (nouvel interrupteur L'essentiel · Tous les produits) pour toute période : famille ›
 *      catégorie › produit, pièces, CA TTC et HT, prix moyen, coût matière, food cost, marge brute, part du CA,
 *      évolution ; « Exporter en PDF » (la même table, au gabarit A4 des documents : pdf.php) ;
 *   B  (en option) dans Semaine : le tableau « jour par jour », un produit par ligne, un jour par colonne. */
(function () {
  'use strict';
  const API = '../api/cockpit', SHOP = '4';
  const sp = s => String(s).replace(/[  ]/g, ' ');
  const nf = (v, d) => sp(Number(v).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d }));
  const n0 = v => v == null || isNaN(v) ? '—' : nf(Math.round(v), 0);
  const n1 = v => v == null || isNaN(v) ? '—' : nf(v, 1);
  const e0 = v => v == null || isNaN(v) ? '—' : n0(v) + ' €';
  const e2 = v => v == null || isNaN(v) ? '—' : nf(v, 2) + ' €';
  const k1 = v => v == null || isNaN(v) ? '—' : Math.abs(v) >= 1000 ? sp((v / 1000).toLocaleString('fr-BE', { maximumFractionDigits: 1 })) + ' k€' : e0(v);
  const pc = v => v == null || isNaN(v) ? '—' : n1(v) + ' %';
  const sg = v => { const r = Math.round(v * 10) / 10; return (r > 0 ? '+' : r < 0 ? '−' : '') + n1(Math.abs(r)) + ' %'; };
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const somme = a => (a || []).reduce((s, x) => s + (x || 0), 0);
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const MOISL = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const JL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const COUL = ['#8D1D2C', '#C08A2B', '#3F7A52', '#5C6F91', '#B5654A', '#7A5C8E', '#2F8F8C', '#A3A04A', '#9C7B6B', '#6B6B6B', '#C45C7B', '#4C8DB0'];
  const jd = s => new Date(s + 'T12:00:00');
  const iso = t => t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0');
  const plus = (s, n) => { const t = jd(s); t.setDate(t.getDate() + n); return iso(t); };
  const dfr = s => (+s.slice(8, 10)) + ' ' + MOIS[+s.slice(5, 7) - 1];
  const jourLong = s => JL[jd(s).getDay()] + ' ' + (+s.slice(8, 10)) + ' ' + MOISL[+s.slice(5, 7) - 1] + ' ' + s.slice(0, 4);
  const jourCourt = s => JL[jd(s).getDay()].slice(0, 3) + '. ' + (+s.slice(8, 10));
  const AUJ = iso(new Date());
  const get = p => fetch(API + p + (p.includes('?') ? '&' : '?') + '_cache=900', { headers: { Accept: 'application/json' } }).then(r => r.json());
  const ico = d => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"></path></svg>`;
  const I_PDF = 'M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M12 12v6M9 15l3 3 3-3';

  // Les règles de l'écran (analyse.js) : la flèche, l'état en mots, l'échelle de la marge, la marge réalisée.
  function fleche(v) {
    if (v == null || isNaN(v)) { return '<span class="an-f mu">—</span>'; }
    const [cl, f] = v >= 5 ? ['up', '▲'] : v > -5 ? ['flat', '▶'] : v > -15 ? ['warn', '▼'] : ['down', '▼'];
    return `<span class="an-f ${cl}">${f} ${sg(v)}</span>`;
  }
  const etatEvo = v => v == null || isNaN(v) ? null : v >= 5 ? { sig: 'green', mot: 'en hausse' } : v > -5 ? { sig: 'neutre', mot: 'stable' } : { sig: 'prize', mot: 'en baisse' };
  const zoneMarge = v => v == null || isNaN(v) ? null : v < 40 ? { sig: 'stop', cl: 'ko', mot: 'faible' } : v < 60 ? { sig: 'prize', cl: 'att', mot: 'à surveiller' } : { sig: 'green', cl: 'ok', mot: 'bonne' };
  /** Le food cost (coût matière ÷ CA HT) sur la même échelle, retournée : 40 % et moins bon, 40 à 60 % à surveiller, au-delà faible. */
  const zoneFc = v => v == null || isNaN(v) ? null : zoneMarge(100 - v);
  function margeDe(q, ca, ttc, ht, cout) {
    const caHt = ttc && ht ? ca * ht / ttc : null;
    if (!q) { return { caHt, marge: 0 }; }
    if (cout == null || caHt == null) { return { caHt, marge: null }; }
    const taux = !(Math.abs(ca / q / ttc - 1) <= 0.15);
    return { caHt, marge: taux ? caHt * (1 - cout / ht) : caHt - q * cout };
  }
  const coutDe = p => { const c = p.cout; return c != null && p.prixHt && c < p.prixHt && c >= 0.05 * p.prixHt ? c : null; };
  const pt = s => `<i class="an-pt an-pt--${s}" aria-hidden="true"></i>`;

  const CSS = `
  .an-racine .mq-frise { display: grid; grid-template-columns: repeat(14, minmax(0, 1fr)); gap: 6px; align-items: end; height: 118px; padding: 4px 2px 0; }
  .an-racine .mq-j { display: grid; grid-template-rows: 1fr auto auto; gap: 4px; height: 100%; padding: 0; border: 0; background: none; font: inherit; cursor: pointer; text-align: center; }
  .an-racine .mq-j .c { display: flex; align-items: flex-end; justify-content: center; min-height: 0; }
  .an-racine .mq-j .c b { display: block; width: 70%; max-width: 34px; border-radius: 3px 3px 0 0; background: #E4D6CF; }
  .an-racine .mq-j.on .c b { background: #8D1D2C; }
  .an-racine .mq-j.auj .c b { background: repeating-linear-gradient(135deg, #E4D6CF 0 4px, #F3ECE8 4px 8px); }
  .an-racine .mq-j .v { font-size: 10.5px; color: var(--muted-2); font-variant-numeric: tabular-nums; }
  .an-racine .mq-j .l { font-size: 11px; color: var(--muted); white-space: nowrap; }
  .an-racine .mq-j.on .v, .an-racine .mq-j.on .l { color: #8D1D2C; }
  .an-racine .mq-t { width: 100%; border-collapse: collapse; font-size: 12.5px; font-variant-numeric: tabular-nums; }
  .an-racine .mq-t th { padding: 8px 8px; text-align: right; font-weight: 400; font-size: 10px; letter-spacing: 0.06em; text-transform: uppercase; color: var(--muted); background: var(--table-head); border-bottom: 1px solid var(--line); white-space: nowrap; }
  .an-racine .mq-t th:first-child { text-align: left; }
  .an-racine .mq-t td { padding: 6px 8px; border-top: 1px solid var(--row-line); color: var(--ink); text-align: right; white-space: nowrap; }
  .an-racine .mq-t td:first-child { text-align: left; white-space: normal; }
  .an-racine .mq-t td small { margin-left: 8px; font-size: 10.5px; color: var(--muted); }
  .an-racine .mq-t tr.fam td { background: var(--total-line); border-top: 1px solid var(--line); }
  .an-racine .mq-t tr.fam td:first-child { display: flex; align-items: center; gap: 8px; }
  .an-racine .mq-t tr.fam i { width: 9px; height: 9px; border-radius: 2px; flex: none; }
  .an-racine .mq-t tr.cat td { color: var(--muted-2); }
  .an-racine .mq-t tr.cat td:first-child { padding-left: 25px; font-size: 10.5px; letter-spacing: 0.06em; text-transform: uppercase; color: var(--muted); }
  .an-racine .mq-t tr.pr td:first-child { padding-left: 25px; }
  .an-racine .mq-t tr.tot td { border-top: 1px solid var(--line); background: var(--total-line); }
  .an-racine .mq-t .mu, .an-racine .mq-t .z { color: var(--muted); }
  .an-racine .mq-t .best { color: #8D1D2C; }
  .an-racine .mq-t .ok { color: var(--green); } .an-racine .mq-t .att { color: var(--prize-ink); } .an-racine .mq-t .ko { color: #B03048; }
  .an-racine .mq-t th button { padding: 0; border: 0; background: none; font: inherit; letter-spacing: inherit; text-transform: inherit; color: var(--accent); cursor: pointer; text-decoration: underline; text-underline-offset: 2px; }
  .an-racine .mq-t th.sep, .an-racine .mq-t td.sep { border-left: 1px solid var(--line); }
  .an-racine .mq-h { display: flex; align-items: center; gap: 12px; margin: 0 0 10px; }
  .an-racine .mq-h h3 { margin: 0; }
  .an-racine .mq-h > :last-child { margin-left: auto; }
  .an-racine .mq-h .an-seg { margin: 0; }
  .an-racine .mq-act { display: inline-flex; gap: 8px; }
  .an-racine .mq-note { position: absolute; top: -11px; right: 14px; padding: 2px 8px; border: 1px dashed #8D1D2C; border-radius: 6px; background: #fff; font-size: 10.5px; color: #8D1D2C; letter-spacing: 0.04em; }
  .an-racine .mq-neuf { position: relative; outline: 1.5px dashed #8D1D2C; outline-offset: 3px; }
  .an-racine .an-seg button.mq-neuf { outline-offset: 1px; }
  .an-racine .an-ligne .an-seg { margin: 0; }`;
  function style() { if (!document.getElementById('mq-css')) { const s = document.createElement('style'); s.id = 'mq-css'; s.textContent = CSS; document.head.appendChild(s); } }

  /** Les produits d'une lecture de période : leur marge, leur coût matière, leur food cost (dans l'ordre et les couleurs de l'écran). */
  function produitsDe(per) {
    const coul = {}; per.groupes.forEach((g, i) => { coul[g.nom] = COUL[i % COUL.length]; });
    const L = per.produits.map(p => {
      const q = somme(p.q), v = somme(p.v), M = margeDe(q, v, p.prix, p.prixHt, coutDe(p));
      const cm = M.marge != null && M.caHt != null ? M.caHt - M.marge : null;
      return { ...p, qt: q, vt: v, caHt: M.caHt, marge: M.marge, cm, fc: cm != null && M.caHt ? 100 * cm / M.caHt : null };
    });
    return { L, coul, groupes: per.groupes.map(g => g.nom) };
  }
  /** Les totaux d'un ensemble de produits ; coût et food cost sur les seuls produits dont la recette a son coût. */
  function totaux(P) {
    const C = P.filter(p => p.cm != null), caC = somme(C.map(p => p.caHt));
    return { q: somme(P.map(p => p.qt)), v: somme(P.map(p => p.vt)), ht: somme(P.map(p => p.caHt || 0)), cm: somme(C.map(p => p.cm)), marge: somme(C.map(p => p.marge)),
      fc: caC ? 100 * somme(C.map(p => p.cm)) / caC : null, vp: somme(P.map(p => p.vp || 0)), qp: somme(P.map(p => p.qp || 0)), manque: P.length - C.length };
  }

  /** L'interrupteur de la page : L'essentiel · Tous les produits (nouveau), devant la recherche. */
  function interrupteur(R, vue) {
    const l = R.querySelector('.an-ligne');
    l.insertAdjacentHTML('afterbegin', `<div class="an-seg mq-neuf" role="group" aria-label="La vue"><button type="button" class="${vue === 'essentiel' ? 'on' : ''}">L’essentiel</button><button type="button" class="${vue === 'tous' ? 'on' : ''}">Tous les produits</button></div>`);
  }

  /** La table complète : famille › catégorie › produit, et le total. o : { D: lecture, face: « face au mardi d'avant », titre, sous }. */
  function tableComplete(per, o) {
    const { L, coul, groupes } = produitsDe(per), T = totaux(L);
    const evo = (v, vp, j, jp) => vp > 0 ? fleche(100 * ((v / j) / (vp / jp) - 1)) : '<span class="an-f mu">nouveau</span>';
    const j = per.jours, jp = per.precedent.jours;
    const cells = (t, prix) => {
      const zf = zoneFc(t.fc);
      return `<td>${n0(t.q)}</td><td>${e2(t.v)}</td><td>${e2(t.ht)}</td><td class="mu">${prix != null ? e2(prix) : ''}</td>
        <td>${t.cm != null && !(t.manque && !t.cm) ? e2(t.cm) : '<span class="mu">coût manquant</span>'}</td><td class="${zf ? zf.cl : 'mu'}">${pc(t.fc)}</td>
        <td>${t.cm != null && !(t.manque && !t.cm) ? e2(t.marge) : '—'}</td><td class="mu">${pc(T.v ? 100 * t.v / T.v : null)}</td><td class="sep">${evo(t.v, t.vp, j, jp)}</td>`;
    };
    const corps = groupes.map(g => {
      const P = L.filter(p => p.groupe === g);
      if (!P.length) { return ''; }
      const cats = [...new Set(P.map(p => p.cat))].map(c => ({ c, P: P.filter(p => p.cat === c).sort((a, b) => b.vt - a.vt) })).map(x => ({ ...x, T: totaux(x.P) })).sort((a, b) => b.T.v - a.T.v);
      return `<tr class="fam"><td><i style="background:${coul[g]}"></i>${esc(g)}</td>${cells(totaux(P))}</tr>`
        + cats.map(x => `<tr class="cat"><td>${esc(x.c)}</td>${cells(x.T)}</tr>`
          + x.P.map(p => `<tr class="pr"><td>${esc(p.nom)}</td>${cells({ q: p.qt, v: p.vt, ht: p.caHt, cm: p.cm, marge: p.marge, fc: p.fc, vp: p.vp, manque: p.cm == null ? 1 : 0 }, p.qt ? p.vt / p.qt : null)}</tr>`).join('')).join('');
    }).join('');
    return `<section class="an-carte mq-neuf"><span class="mq-note">nouveau</span>
      <div class="mq-h"><h3>${o.titre} <small>${o.sous}</small></h3>
        <span class="mq-act"><button type="button" class="an-btn">Tout replier</button><button type="button" class="an-btn">${ico(I_PDF)}Exporter en PDF</button></span></div>
      <table class="mq-t"><thead><tr><th>Famille · catégorie · produit</th><th>Pièces</th><th>CA TTC</th><th>CA HT</th><th>Prix moyen</th><th>Coût matière</th><th>Food cost</th><th>Marge brute</th><th>Part du CA</th><th class="sep">${esc(o.face)}</th></tr></thead>
      <tbody>${corps}<tr class="tot"><td>Total ${esc(o.total)}</td>${cells(T)}</tr></tbody></table>
      <p class="an-src">Food cost : coût matière ÷ CA HT (<span class="ok">40 % et moins</span>, <span class="att">40 à 60 %</span>, <span class="ko">plus de 60 %</span>) · coût matière : pièces × coût de la recette (TF Buddy) ; une recette sans coût est dite « coût manquant » et sort du food cost et de la marge · ${esc(o.face)}, au jour · un clic sur un produit ouvre sa fiche · l’export PDF reprend la même table, au gabarit des documents</p></section>`;
  }

  /* --- A · un jour, tous les produits ------------------------------------------------------------------------------- */
  async function A(D) {
    style();
    const P7 = plus(D, -7), du14 = plus(AUJ, -13);
    const [per, frise, sj, sp7] = await Promise.all([
      get(`/dashboard/analyse/periode?shop=${SHOP}&du=${D}&au=${D}&prec=${P7}`),
      get(`/dashboard/analyse/periode?shop=${SHOP}&du=${du14}&au=${AUJ}`),
      get(`/ventes/stats?shop=${SHOP}&vue=jour&date=${D}`),
      get(`/ventes/stats?shop=${SHOP}&vue=jour&date=${P7}`)]);
    const R = document.querySelector('.an-racine');
    const jAvant = JL[jd(D).getDay()] + ' d’avant';
    interrupteur(R, 'tous');
    // La barre : « Jour » en tête du choix, le jour en toutes lettres, ‹ › d'un jour à l'autre.
    R.querySelector('.an-pers').innerHTML = `<div class="an-seg an-seg--p" role="group" aria-label="La période">${[['jour', 'Jour'], ['semaine', 'Semaine'], ['mois', 'Mois'], ['trimestre', 'Trimestre'], ['annee', 'Année'], ['sem13', '13 semaines'], ['plage', 'Du … au']]
      .map(([t, l]) => `<button type="button" class="${t === 'jour' ? 'on mq-neuf' : ''}">${l}</button>`).join('')}</div>
      <span class="an-nav"><button type="button" class="an-btn an-btn--p">‹</button><b>${esc(jourLong(D))}</b><button type="button" class="an-btn an-btn--p">›</button></span>
      <span class="an-per">comparé au ${esc(jAvant)}, le ${esc(dfr(P7))}</span>`;

    const { L } = produitsDe(per), T = totaux(L);
    const pct = T.vp > 0 ? 100 * (T.v / T.vp - 1) : null, et = etatEvo(pct);
    const tk = sj.totaux ? sj.totaux.tickets : null, tkp = sp7.totaux ? sp7.totaux.tickets : null, zf = zoneFc(T.fc);
    const res = `<section class="an-res" aria-label="Résumé du jour"><div class="an-res-l1">
        <div class="an-res-v"><span class="an-res-kv">${e0(T.v)}</span>${et ? `<span class="an-res-et">${et.sig !== 'neutre' ? pt(et.sig) : ''}${esc(et.mot)}</span>` : ''}</div>
        <div class="an-res-q">de chiffre d’affaires TTC<span>${fleche(pct)} face au ${esc(jAvant)} (${e0(T.vp)})</span></div>
        <div class="an-res-c"><p>${n0(T.q)} pièces vendues<span>${n0(T.qp)} le ${esc(jAvant)}</span></p><p>Panier moyen ${tk ? e2(T.v / tk) : '—'}<span>${tk ? n0(tk) + ' tickets' : ''}${tkp ? ' · ' + n0(tkp) + ' le ' + esc(jAvant) : ''}</span></p></div>
        <div class="an-res-c an-res-sep"><p>Marge brute ${e0(T.marge)}<span>${zf ? pt(zf.sig) + 'food cost ' + pc(T.fc) + ' du CA HT : ' + zf.mot : ''}</span></p><p>${n0(L.length)} références vendues<span>${T.manque ? T.manque + ' sans coût de recette' : 'toutes avec leur coût de recette'}</span></p></div>
      </div></section>`;
    // La frise des 14 derniers jours : le jour regardé en Ruby, aujourd'hui hachuré (en cours) ; un clic ouvre le jour.
    const jours = frise.tranches.map(t => t[0]), tv = frise.total.v, mx = Math.max(...tv, 1);
    const fr = `<section class="an-carte mq-neuf" style="margin-bottom:14px"><span class="mq-note">nouveau</span><h3>Les 14 derniers jours <small>le chiffre TTC de chaque jour · un clic ouvre le jour</small></h3>
      <div class="mq-frise">${jours.map((d, i) => `<button type="button" class="mq-j${d === D ? ' on' : ''}${d === AUJ ? ' auj' : ''}" title="${esc(jourLong(d))}">
        <span class="c"><b style="height:${(100 * tv[i] / mx).toFixed(1)}%"></b></span><span class="v">${k1(tv[i])}</span><span class="l">${esc(jourCourt(d))}${d === AUJ ? ' *' : ''}</span></button>`).join('')}</div>
      <p class="an-src">* aujourd’hui, en cours · le jour regardé en rouge</p></section>`;
    R.querySelector('.an-corps').innerHTML = res + fr + tableComplete(per, { titre: 'Tous les produits', sous: jourLong(D), face: 'face au ' + jAvant, total: 'du jour' });
  }

  /* --- C · une période, tous les produits --------------------------------------------------------------------------- */
  async function C(du, au) {
    style();
    const per = await get(`/dashboard/analyse/periode?shop=${SHOP}&du=${du}&au=${au}`);
    const R = document.querySelector('.an-racine');
    interrupteur(R, 'tous');
    const res = R.querySelector('.an-corps .an-res');
    R.querySelector('.an-corps').innerHTML = (res ? res.outerHTML : '')
      + tableComplete(per, { titre: 'Tous les produits', sous: 'du ' + dfr(per.du) + ' au ' + dfr(per.au) + ' ' + per.au.slice(0, 4) + ' · ' + per.jours + ' jours', face: 'face aux ' + per.precedent.jours + ' jours d’avant', total: 'de la période' });
  }

  /* --- B · jour par jour, dans une semaine (option) ----------------------------------------------------------------- */
  async function B(du, au) {
    style();
    const per = await get(`/dashboard/analyse/periode?shop=${SHOP}&du=${du}&au=${au}&prec=${plus(du, -7)}`);
    const R = document.querySelector('.an-racine');
    const { L, coul, groupes } = produitsDe(per);
    const jours = per.tranches.map(t => t[0]);
    const cel = (x, best) => !x ? '<td class="z">·</td>' : `<td class="${best ? 'best' : ''}">${n0(x)}</td>`;
    const corps = groupes.map(g => {
      const P = L.filter(p => p.groupe === g).sort((a, b) => b.vt - a.vt);
      if (!P.length) { return ''; }
      const gq = jours.map((d, i) => somme(P.map(p => p.q[i])));
      return `<tr class="fam"><td><i style="background:${coul[g]}"></i>${esc(g)}</td>${gq.map(x => `<td>${n0(x)}</td>`).join('')}<td class="sep">${n0(somme(gq))}</td><td>${e2(somme(P.map(p => p.vt)))}</td></tr>`
        + P.map(p => { const m = Math.max(...p.q), seul = p.q.filter(x => x === m).length === 1; return `<tr><td>${esc(p.nom)}<small>${esc(p.cat)}</small></td>${p.q.map(x => cel(x, seul && x > 0 && x === m)).join('')}<td class="sep">${n0(p.qt)}</td><td>${e2(p.vt)}</td></tr>`; }).join('');
    }).join('');
    const tq = jours.map((d, i) => per.total.q[i]), tv = jours.map((d, i) => per.total.v[i]);
    const carte = `<section class="an-carte mq-neuf" style="margin-top:14px"><span class="mq-note">option</span>
      <div class="mq-h"><h3>Jour par jour, produit par produit <small>du ${esc(dfr(du))} au ${esc(dfr(au))} · un clic sur un jour l’ouvre</small></h3>
        <div class="an-seg"><button type="button" class="on">Pièces</button><button type="button">Chiffre</button></div></div>
      <table class="mq-t"><thead><tr><th>Produit</th>${jours.map(d => `<th><button type="button" title="${esc(jourLong(d))}">${esc(jourCourt(d))}</button></th>`).join('')}<th class="sep">Semaine</th><th>Chiffre TTC</th></tr></thead>
      <tbody>${corps}<tr class="tot"><td>Pièces</td>${tq.map(x => `<td>${n0(x)}</td>`).join('')}<td class="sep">${n0(somme(tq))}</td><td>${e2(somme(tv))}</td></tr>
        <tr class="tot"><td>Chiffre TTC</td>${tv.map(x => `<td>${k1(x)}</td>`).join('')}<td class="sep"></td><td></td></tr></tbody></table>
      <p class="an-src">En rouge : le meilleur jour de chaque produit (s’il n’y en a qu’un) · « · » : pas vendu ce jour-là · « Chiffre » montre les mêmes cases en euros TTC</p></section>`;
    R.querySelector('.an-corps .an-g2').insertAdjacentHTML('afterend', carte);
  }

  window.Maquette = { A, B, C };
})();
