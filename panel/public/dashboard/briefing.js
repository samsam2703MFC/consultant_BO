/* Dashboard magasin › Les chiffres › Briefing du lundi (12/12/2026, spec docs/superpowers/specs/2026-12-12-briefing-lundi-design.md).
 *
 * Une feuille A4 que le franchisé présente à son équipe le lundi, à l'écran ou imprimée : trois questions sur la semaine
 * close — le trafic augmente-t-il, nos clients sont-ils contents, nos vendeuses vendent-elles bien, et des produits à
 * grosse marge — puis les défis de la semaine qui commence. La mise en page est celle de la maquette validée
 * (panel/docs/maquettes/briefing-lundi/maquette.html), bloc pour bloc.
 *   le briefing     GET …/dashboard/briefing?shop=&date=   (panel/src/briefing.php, brfAssembler)
 * Chaque partie du JSON peut être {indispo, raison} : elle dit « Indisponible » à sa place, la raison au survol ; les
 * autres s'affichent. Une partie `partiel` le dit en petit (« données partielles »). Par vendeuse : le prénom, les articles
 * par ticket, la marge en % et un mot — jamais un montant en euros.
 * Les défis : chaque question porte `data-defi="<clé>"` (la saisie s'y ajoutera, Task 5).
 *
 * Une page autonome, sans compilation : `window.DashBriefing.racine(shop, {apiBase, nomShop, aller})` rend l'élément du
 * module, gardé d'un rendu du dashboard à l'autre ; `relire()` relit la semaine affichée.
 * Barre d'outils (à l'écran seulement) : la semaine (les 12 dernières closes), « Présenter » (plein écran, la feuille
 * agrandie), « Imprimer A4 » (la feuille seule, une page : briefing.css).
 */
(function () {
  'use strict';

  const NB = ' ';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const MOIS_C = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const MOTS = ['zéro', 'une', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix'];
  const VENDEUSES_MIN = 3;   // la feuille serrée garde au moins trois vendeuses ; les autres sont comptées sous le tableau
  const FAMILLES_MAX = 4;

  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const milliers = s => s.replace(/\B(?=(\d{3})+(?!\d))/g, NB);
  /** « 1 130 », « 1,58 », « −0,4 » : virgule, espace insécable pour les milliers, vrai signe moins. */
  function nf(v, d) {
    const a = Math.abs(v).toFixed(d), neg = v < 0 && Number(a) !== 0;
    const [e, f] = a.split('.');
    return (neg ? '−' : '') + milliers(e) + (f ? ',' + f : '');
  }
  const eur = v => nf(Math.round(v), 0) + NB + '€';
  const pct = (v, d) => nf(v, d) + NB + '%';
  const signe = (v, d) => (v > 0 && Number(Math.abs(v).toFixed(d)) !== 0 ? '+' : '') + nf(v, d);
  const isoN = iso => parseInt(String(iso || '').slice(6), 10) || '';
  const isoAn = iso => parseInt(String(iso || '').slice(0, 4), 10) || '';
  const jma = s => { const [a, m, j] = String(s).split('-').map(Number); return { a, m: m - 1, j }; };
  const jour1 = j => j === 1 ? '1<sup>er</sup>' : String(j);
  /** « du 1er au 7 décembre 2026 », « du 30 novembre au 6 décembre » (sans l'année si $an est faux). */
  function periode(du, au, an) {
    const d = jma(du), f = jma(au);
    const fin = jour1(f.j) + ' ' + MOIS[f.m] + (an ? ' ' + f.a : '');
    if (d.a !== f.a) { return 'du ' + jour1(d.j) + ' ' + MOIS[d.m] + (an ? ' ' + d.a : '') + ' au ' + fin; }
    return 'du ' + jour1(d.j) + (d.m !== f.m ? ' ' + MOIS[d.m] : '') + ' au ' + fin;
  }
  const dateLongue = s => { const d = jma(s); return jour1(d.j) + ' ' + MOIS[d.m] + ' ' + d.a; };
  const pluriel = (n, un, plus) => (Math.abs(n) < 2 ? un : plus);

  const svg = (d, cls) => `<svg class="ico${cls ? ' ' + cls : ''}" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"></path></svg>`;
  const I = {
    gauche: 'M15 18l-6-6 6-6', droite: 'M9 18l6-6-6-6',
    trophee: 'M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4zM7 6H4v2a3 3 0 0 0 3 3M17 6h3v2a3 3 0 0 1-3 3',
    imprimer: 'M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z',
    presenter: 'M3 4h18v12H3zM12 16v4M8 20h8',
  };
  const CIBLE = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"></circle><circle cx="12" cy="12" r="4"></circle><circle cx="12" cy="12" r=".6"></circle></svg>';
  const ETOILE = 'M12 2.8l2.8 5.9 6.4.8-4.7 4.4 1.2 6.4L12 17.2l-5.7 3.1 1.2-6.4L2.8 9.5l6.4-.8z';
  const etoiles = n => '<span class="brf-etoiles" aria-label="' + n + ' étoile' + (n > 1 ? 's' : '') + ' sur 5">'
    + [1, 2, 3, 4, 5].map(i => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${ETOILE}" fill="${i <= n ? 'currentColor' : '#EDE7DE'}"></path></svg>`).join('') + '</span>';

  const st = {
    shop: null, api: '../api/cockpit', nomShop: '', aller: null, el: null,
    data: null, err: null, charge: false, date: null, seq: 0,
    edit: null,   // la saisie ouverte : { cle, texte, cible, err, occupe }
  };

  /* --- la lecture --------------------------------------------------------------------------------------------- */
  function charger() {
    const n = ++st.seq;
    st.charge = true; st.err = null; rendre();
    const prm = new URLSearchParams({ shop: st.shop });
    if (st.date) { prm.set('date', st.date); }
    fetch(st.api + '/dashboard/briefing?' + prm.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(r => r.json().catch(() => ({})).then(j => r.ok && j && j.semaine ? j : Promise.reject(new Error((j && (j.error || j.message)) || ('HTTP ' + r.status)))))
      .then(d => { if (n !== st.seq) { return; } st.data = d; st.date = d.semaine.du; st.charge = false; rendre(); })
      .catch(e => { if (n !== st.seq) { return; } st.charge = false; st.err = e.message || 'lecture impossible'; if (st.data) { st.date = st.data.semaine.du; } rendre(); });   // la semaine affichée reste celle du sélecteur
  }

  /* --- les morceaux de la feuille ----------------------------------------------------------------------------- */
  const indispo = p => !p || p.indispo;
  const motIndispo = (p, mot) => `<span class="brf-indispo" title="${esc((p && p.raison) || 'source muette')}">${mot || 'Indisponible'}</span>`;
  const partiel = (p, quoi) => p && p.partiel ? ` <span class="brf-partiel" title="${esc(quoi || 'une partie des données n’a pas encore été lue')}">données partielles</span>` : '';
  function rep(r) {
    if (r === 'oui') { return '<span class="rep ok">Oui</span>'; }
    if (r === 'presque') { return '<span class="rep or">Presque</span>'; }
    if (r === 'pas_encore') { return '<span class="rep pe">Pas encore</span>'; }
    return '';
  }
  const question = (n, titre, droite, note) => `<div class="brf-q"><span class="nq${n === 'cible' ? ' cible' : ''}">${n === 'cible' ? CIBLE : n}</span><h2>${titre}</h2>${note || ''}${droite || ''}</div>`;

  function entete(d) {
    const e = d.entete || {}, s = d.semaine, p = e.place;
    let place;
    if (indispo(p)) { place = 'Place dans le réseau : ' + motIndispo(p, 'indisponible'); }
    else {
      place = 'Place dans le réseau : ' + p.rang + ' sur ' + p.sur;
      if (p.avant != null) {
        const g = p.avant - p.rang, a = Math.abs(g), mot = a <= 10 ? MOTS[a] : String(a);
        place += g === 0 ? ', même place que la semaine d’avant' : ', ' + mot + ' ' + pluriel(a, 'place', 'places') + ' ' + (g > 0 ? pluriel(a, 'gagnée', 'gagnées') : pluriel(a, 'perdue', 'perdues'));
      }
    }
    return `<div class="brf-head"><img src="../assets/img/logo.png" alt="L'Atelier By">
      <div class="brf-type"><span class="t">Briefing du lundi</span>${esc(e.magasin || st.nomShop)} · semaine ${isoN(s.iso)} · ${periode(s.du, s.au, true)}<br>${place}</div></div>`;
  }

  function mot(d) {
    const m = d.mot;
    if (indispo(m)) { return `<div class="brf-mot"><div class="l1">${motIndispo(m)}</div></div>`; }
    const bravo = /^Bravo/.test(m.titre || '');
    const ico = bravo ? `<span style="color:var(--prize);display:inline-flex">${svg(I.trophee)}</span>` : `<span style="color:var(--accent);display:inline-flex">${CIBLE}</span>`;
    return `<div class="brf-mot"><div class="l1">${ico}<span>${esc(m.titre)}</span></div>${m.detail ? `<div class="l2">${esc(m.detail)}</div>` : ''}</div>`;
  }

  function chiffres(d) {
    const c = d.chiffres, s = d.semaine, ns = isoN(s.iso), nn = isoN(s.suivante.iso);
    const cel = (lab, v, n) => `<div><div class="lab">${lab}</div>${v}${n}</div>`;
    if (indispo(c)) {
      const v = `<div class="v brf-afixer">${motIndispo(c)}</div>`;
      return `<div class="brf-refs">${cel('Objectif S' + ns, v, '')}${cel('Objectif S' + nn, v, '')}${cel('Chiffre d’affaires', v, '')}${cel('Poubelles', v, '')}</div>`;
    }
    const R = c.raisons || {};
    // 1. l'objectif de la semaine briefée
    let o1;
    if (c.objectifPct != null && c.objectifCible != null) {
      o1 = cel('Objectif S' + ns, `<div class="v ${c.objectifPct >= 100 ? 'ok' : 'or'}">${pct(Math.round(c.objectifPct), 0)}</div>`,
        `<div class="n">${eur(c.objectifRealise)} sur ${eur(c.objectifCible)}</div>`);
    } else {
      o1 = cel('Objectif S' + ns, `<div class="v brf-afixer" title="${esc(R.objectif || 'aucun objectif pour cette semaine')}">objectif à fixer</div>`,
        `<div class="n">${c.objectifRealise != null ? eur(c.objectifRealise) + ' réalisés' : ''}</div>`);
    }
    // 2. l'objectif de la semaine qui commence
    const o2 = c.objectifSuivant != null
      ? cel('Objectif S' + nn, `<div class="v">${eur(c.objectifSuivant)}</div>`, `<div class="n">${periode(s.suivante.du, s.suivante.au, false)}</div>`)
      : cel('Objectif S' + nn, `<div class="v brf-afixer" title="${esc(R.objectifSuivant || 'aucun objectif pour cette semaine')}">objectif à fixer</div>`, `<div class="n">${periode(s.suivante.du, s.suivante.au, false)}</div>`);
    // 3. le CA face au N-1
    const ca = c.caN1Pct != null
      ? cel('Chiffre d’affaires', `<div class="v ${c.caN1Pct >= 0 ? 'ok' : 'or'}">${signe(c.caN1Pct, 1)}${NB}%</div>`, `<div class="n">sur la semaine ${ns} de ${isoAn(s.iso) - 1}</div>`)
      : cel('Chiffre d’affaires', '<div class="v brf-afixer">—</div>', '<div class="n">pas d’an passé à comparer</div>');
    // 4. les poubelles en % du chiffre (repère 3 %)
    let pb;
    if (c.poubellesPct != null) {
      const trop = c.poubellesPct > 3, e = c.poubellesEcart;
      const n = trop ? '<div class="n or">objectif sous 3' + NB + '%</div>'
        : `<div class="n${e != null ? (e <= 0 ? ' ok' : ' or') : ''}">du chiffre${e != null ? ', ' + signe(e, 1) + ' ' + pluriel(e, 'point', 'points') : ''}</div>`;
      const top = (c.poubellesTop || []).map(x => x.nom).filter(Boolean).join(', ');
      pb = `<div${top ? ` title="${esc('Les plus jetés : ' + top)}"` : ''}><div class="lab">Poubelles</div><div class="v${trop ? ' or' : ''}">${pct(c.poubellesPct, 1)}</div>${n}</div>`;
    } else {
      pb = cel('Poubelles', `<div class="v brf-afixer" title="${esc(R.poubelles || 'invendus non lus')}">—</div>`, '<div class="n">invendus non lus</div>');
    }
    return `<div class="brf-refs">${o1}${o2}${ca}${pb}</div>`;
  }

  function courbe(sem) {
    if (!sem || sem.length < 2) { return '<svg viewBox="0 0 220 78" preserveAspectRatio="none" aria-hidden="true"></svg>'; }
    const vals = sem.flatMap(s => [s.tickets, s.n1]).filter(v => v != null);
    let min = Math.min(...vals), max = Math.max(...vals);
    const marge = Math.max((max - min) * 0.08, 1); min -= marge; max += marge;
    const x = i => (6 + i * 208 / (sem.length - 1)).toFixed(1);
    const y = v => (72 - (v - min) / (max - min) * 64).toFixed(1);
    let h = [8, 40, 72].map(g => `<line x1="0" x2="220" y1="${g}" y2="${g}" stroke="#e6e0d8" stroke-width="1" vector-effect="non-scaling-stroke"></line>`).join('');
    // le N-1, par morceaux (une semaine sans N-1 coupe la ligne)
    let run = [];
    const fin = () => { if (run.length > 1) { h += `<polyline points="${run.join(' ')}" fill="none" stroke="#B8B2A8" stroke-width="1.6" stroke-dasharray="4 3" vector-effect="non-scaling-stroke"></polyline>`; } run = []; };
    sem.forEach((s, i) => { if (s.n1 == null) { fin(); } else { run.push(x(i) + ',' + y(s.n1)); } });
    fin();
    h += `<polyline points="${sem.map((s, i) => x(i) + ',' + y(s.tickets)).join(' ')}" fill="none" stroke="#B03048" stroke-width="2.4" vector-effect="non-scaling-stroke"></polyline>`;
    return `<svg viewBox="0 0 220 78" preserveAspectRatio="none" aria-hidden="true">${h}</svg>`;
  }

  function trafic(d) {
    const t = d.trafic;
    if (indispo(t)) { return `<div class="brf-bloc">${question(1, 'Le trafic augmente-t-il&nbsp;?', '')}<div>${motIndispo(t)}</div></div>`; }
    const sem = t.semaines || [], an = isoAn(d.semaine.iso);
    let ecart;
    if (t.n1 != null && t.ecartPct != null) {
      ecart = `<div class="${t.ecart >= 0 ? 'ok' : 'or'}" style="margin-top:4px">${signe(t.ecartPct, 1)}${NB}% sur l’an passé<br>(${signe(t.ecart, 0)} ${pluriel(t.ecart, 'client', 'clients')})</div>`;
    } else {
      ecart = `<div class="m" style="margin-top:4px"${t.n1Motif ? ` title="${esc(t.n1Motif)}"` : ''}>pas d’an passé à comparer</div>`;
    }
    const avecN1 = sem.some(s => s.n1 != null);
    const dessus = t.sur ? `<span class="d ${t.auDessus * 2 > t.sur ? 'ok' : 'm'}">${t.auDessus} ${pluriel(t.auDessus, 'semaine', 'semaines')} sur ${t.sur} au-dessus</span>` : '';
    return `<div class="brf-bloc">${question(1, 'Le trafic augmente-t-il&nbsp;?', rep(t.reponse), partiel(t))}
      <div class="brf-trafic">
        <div><div class="grand">${nf(t.tickets, 0)}</div><div class="m">${pluriel(t.tickets, 'client servi', 'clients servis')}</div>${ecart}</div>
        <div>${courbe(sem)}<div class="pl"><span>${sem.length ? 'S' + isoN(sem[0].iso) : ''}</span><span>${sem.length ? 'S' + isoN(sem[sem.length - 1].iso) : ''}</span></div></div>
      </div>
      <div class="leg"><span><i style="background:var(--chart-real)"></i>${an}</span>${avecN1 ? `<span><i style="background:var(--faint)"></i>même semaine ${an - 1}</span>` : ''}${dessus}</div></div>`;
  }

  function avis(a, bas) {
    if (!a) { return ''; }
    const t = a.texte ? '« ' + esc(a.texte) + ' »' : '<span class="m">(sans commentaire)</span>';
    return `<div class="brf-avis">${etoiles(a.note)}<div class="t">${t} <span class="${bas ? 'or' : 'm'}">${bas ? 'à voir en équipe · ' : ''}${esc(a.jour || '')}</span></div></div>`;
  }

  function clients(d) {
    const c = d.clients;
    if (indispo(c)) { return `<div class="brf-bloc">${question(2, 'Nos clients sont-ils contents&nbsp;?', '')}<div>${motIndispo(c)}</div></div>`; }
    const sem = c.semaineN ? `${c.semaineN} cette semaine, moyenne ${nf(c.semaineMoyenne, 1)}` : 'aucun avis cette semaine';
    return `<div class="brf-bloc">${question(2, 'Nos clients sont-ils contents&nbsp;?', rep(c.reponse), partiel(c))}
      <div class="brf-note"><div><span class="grand">${c.note != null ? nf(c.note, 1) : '—'}</span><span class="m"> / 5 sur Google</span></div>
        <div class="m">${nf(c.avis || 0, 0)} avis · ${sem}</div></div>
      ${avis(c.meilleur, false)}${avis(c.plusBas, true)}</div>`;
  }

  /** La couleur du mot d'une vendeuse, celle que dit le serveur (`ton`) : ok en vert, or pour l'écart à combler, neutre en gris. */
  function tonVendeuse(l) {
    if (!l.mot) { return null; }
    if (l.ton === 'ok') { return ['ok', 'var(--green)']; }
    if (l.ton === 'or') { return ['or', 'var(--prize)']; }
    return ['m', 'var(--faint)'];
  }

  function vendeuses(d) {
    const v = d.vendeuses, ap = d.aPousser;
    const titre = 'Nos vendeuses vendent-elles bien, et des produits à grosse marge&nbsp;?';
    let corps;
    if (indispo(v)) { corps = `<div>${motIndispo(v)}</div>`; }
    else {
      const L = v.lignes || [], obj = v.objectif, mag = v.margeMagasin;
      const maxA = Math.max(obj ? obj * 1.1 : 0, ...L.map(l => (l.articles || 0) * 1.04), 0.01);
      const lignes = L.map(l => {
        const art = l.articles != null ? `${nf(l.articles, 2)}<span class="mini"><i style="width:${Math.min(100, l.articles / maxA * 100).toFixed(0)}%;background:var(--chart-real)"></i>${obj ? `<b style="left:${Math.min(98, obj / maxA * 100).toFixed(0)}%"></b>` : ''}</span>` : '—';
        const mg = l.marge != null ? `${pct(Math.round(l.marge), 0)}<span class="mini"><i style="width:${Math.max(0, Math.min(100, l.marge)).toFixed(0)}%;background:var(--green)"></i>${mag != null ? `<b style="left:${Math.max(0, Math.min(98, mag)).toFixed(0)}%"></b>` : ''}</span>` : '<span class="m">marge à venir</span>';
        const t = tonVendeuse(l);
        return `<tr${l.mot === 'Top de la semaine' ? ' data-top="1"' : ''}><td>${esc(l.prenom)}</td><td class="num">${art}</td><td class="num">${mg}</td><td class="mot${t ? ' ' + t[0] : ''}">${t ? `<span class="dot" style="background:${t[1]}"></span>${esc(l.mot)}` : ''}</td></tr>`;
      }).join('');
      corps = L.length ? `<table><colgroup><col style="width:18%"><col style="width:24%"><col style="width:24%"><col style="width:34%"></colgroup><thead><tr><th>Vendeuse</th><th class="num">Articles par ticket${obj != null ? `<span class="bas">objectif ${nf(obj, 2)}</span>` : ''}</th><th class="num">Marge de ses ventes${mag != null ? `<span class="bas">magasin ${pct(Math.round(mag), 0)}</span>` : ''}</th><th>Cette semaine</th></tr></thead><tbody>${lignes}</tbody></table><div class="m brf-pied-note brf-autres" hidden></div>`
        : '<div class="m">Aucune vendeuse avec 20 tickets ou plus cette semaine.</div>';
    }
    // les produits à grosse marge à proposer
    let pous;
    if (indispo(ap)) { pous = `<div class="brf-pied-note" style="margin-top:10px">Produits à grosse marge : ${motIndispo(ap, 'indisponibles')}</div>`; }
    else {
      const F = (ap.familles || []).slice(0, FAMILLES_MAX);
      pous = F.length ? `<div class="brf-pousser">${F.map(f => `<div><div class="lab">${esc(f.famille)}</div>${(f.produits || []).map(p => `<div><span>${esc(p.nom)}</span><span class="ok num">${pct(Math.round(p.marge), 0)}</span></div>`).join('')}</div>`).join('')}</div>
        <div class="m brf-pied-note">Les produits à grosse marge à proposer cette semaine : les deux plus margés de chaque famille (marge brute hors TVA, en % du prix).${partiel(ap, 'les tickets de la semaine ne sont pas encore tous lus')}</div>`
        : '<div class="m brf-pied-note" style="margin-top:10px">Pas de produit à grosse marge à proposer : aucun coût de recette connu cette semaine.</div>';
    }
    const jours = (n, quoi) => n > 0 ? n + ' jour' + (n > 1 ? 's' : '') + ' ' + quoi : '';
    const quoiV = [jours(v.joursManquants, 'de tickets pas encore lu' + (v.joursManquants > 1 ? 's' : '')),
      jours(v.margeJoursManquants, 'sans marge chiffrée (pas encore recompté' + (v.margeJoursManquants > 1 ? 's' : '') + ')')].filter(Boolean).join(' · ');
    const note = !indispo(v) && v.partiel ? partiel(v, quoiV) : '';
    return `<div class="brf-bloc brf-vend">${question(3, titre, indispo(v) ? '' : rep(v.reponse), note)}${corps}${pous}</div>`;
  }

  /* --- les défis -------------------------------------------------------------------------------------------- */
  const UNITE = {
    clients: { val: v => nf(Math.round(v), 0) + ' ' + pluriel(v, 'client', 'clients'), cible: v => nf(Math.round(v), 0), muet: 'clients non lus', coul: 'var(--chart-real)' },
    google: { val: v => nf(v, 1), cible: v => nf(v, 1), muet: 'aucun avis', coul: 'var(--prize)' },
    articles: { val: v => nf(v, 2) + ' ' + pluriel(v, 'article', 'articles'), cible: v => nf(v, 2), muet: 'tickets non lus', coul: 'var(--green)' },
  };
  function defi(q, ns, ecrivable) {
    const u = UNITE[q.indicateur] || { val: v => nf(v, 2), cible: v => nf(v, 2), muet: 'pas de valeur', coul: 'var(--chart-real)' };
    const v = q.valeur, c = q.cible;
    const max = Math.max(v || 0, c || 0) * 1.04 || 1;
    const prog = `<div class="prog">${v != null && c != null ? `<i style="width:${Math.min(100, v / max * 100).toFixed(0)}%;background:${u.coul}"></i>` : ''}${c != null ? `<b style="left:${Math.min(99, c / max * 100).toFixed(0)}%"></b>` : ''}</div>`;
    const a = q.avant;
    const avant = a && a.texte ? `<div class="av" title="${esc(a.texte)}">S${ns} : ${a.valeur != null && a.cible != null ? `<span class="${a.valeur >= a.cible ? 'ok' : 'or'}">${u.val(a.valeur)} sur ${u.cible(a.cible)}</span> · ` : ''}« ${esc(a.texte)} »</div>` : '';
    const e = st.edit && st.edit.cle === q.cle ? st.edit : null;
    const bouton = ecrivable && !e ? `<button type="button" class="brf-ed-btn" data-brfecrire="${esc(q.cle)}">${q.texte ? 'Modifier' : 'Écrire notre réponse'}</button>` : '';
    return `<div class="brf-defi" data-defi="${esc(q.cle)}"><div class="k"><span>${esc(q.titre)}</span>${bouton}</div>
      <div class="r brf-defi-texte">${q.texte ? esc(q.texte) : '<span class="brf-vide">À écrire en équipe ce lundi.</span>'}</div>
      <div class="pl"><span>${v != null ? u.val(v) + ' en S' + ns : u.muet + ' en S' + ns}</span><span>${c != null ? 'défi : ' + u.cible(c) : 'défi à fixer'}</span></div>${prog}${avant}${e ? formulaire(q, e) : ''}</div>`;
  }
  /** Le petit formulaire d'un défi (à l'écran seulement) : le texte (300 signes), la cible facultative. */
  function formulaire(q, e) {
    const id = 'brf-ed-' + q.cle;
    return `<form class="brf-edit" data-brfform="${esc(q.cle)}" novalidate>
      <label for="${esc(id)}-t">Notre réponse · ${esc(q.titre)}</label>
      <textarea id="${esc(id)}-t" name="texte" rows="4" maxlength="300">${esc(e.texte)}</textarea>
      <div class="brf-ed-n"><span data-brfn="1">${e.texte.length}</span> / 300</div>
      <label for="${esc(id)}-c">Cible (facultative, vide = celle du réseau)</label>
      <input id="${esc(id)}-c" name="cible" type="number" inputmode="decimal" min="0" max="99999999" step="any" value="${esc(e.cible)}"${e.cibleReseau != null ? ` placeholder="${esc(e.cibleReseau)}"` : ''}>
      ${e.err ? `<div class="brf-ed-err" role="alert">${esc(e.err)}</div>` : ''}
      <div class="brf-ed-act"><button type="submit" class="btn btn--sm btn--primary"${e.occupe ? ' disabled' : ''}>${e.occupe ? 'Enregistrement…' : 'Enregistrer'}</button>
      <button type="button" class="btn btn--sm" data-brfannuler="1"${e.occupe ? ' disabled' : ''}>Annuler</button></div></form>`;
  }
  /** Les défis ne s'écrivent que pour la semaine en cours ou la suivante (la règle du serveur) : le lundi de la semaine
   *  où ils se jouent doit être celui de cette semaine ou de la prochaine, à la date du jour de Bruxelles. */
  function ecrivable(d) {
    const sv = d && d.semaine && d.semaine.suivante && d.semaine.suivante.du;
    if (!sv) { return false; }
    const j = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Brussels' }).format(new Date());   // aaaa-mm-jj
    const [a, m, jj] = j.split('-').map(Number);
    const t = new Date(Date.UTC(a, m - 1, jj));
    t.setUTCDate(t.getUTCDate() - ((t.getUTCDay() + 6) % 7));
    const f = x => x.toISOString().slice(0, 10), lundi = f(t);
    t.setUTCDate(t.getUTCDate() + 7);
    return sv === lundi || sv === f(t);
  }
  function ouvrir(cle) {
    const q = ((st.data && st.data.defis) || []).find(x => x.cle === cle);
    if (!q) { return; }
    st.edit = { cle, texte: q.texte || '', cible: q.cibleSaisie != null ? String(q.cibleSaisie) : '', cibleReseau: q.cible != null && q.cibleSaisie == null ? q.cible : null, err: '', occupe: false };
    rendre();
    const t = st.el.querySelector('[data-brfform] textarea');
    if (t) { t.focus(); t.setSelectionRange(t.value.length, t.value.length); }
  }
  function fermer() { if (st.edit && !st.edit.occupe) { st.edit = null; rendre(); } }
  function enregistrer() {
    const e = st.edit, d = st.data;
    if (!e || e.occupe || !d) { return; }
    const c = String(e.cible).trim().replace(',', '.');
    if (c !== '' && !(Number.isFinite(Number(c)) && Number(c) >= 0 && Number(c) <= 99999999)) { e.err = 'La cible doit être un nombre de 0 à 99 999 999.'; rendre(); return; }
    e.occupe = true; e.err = ''; rendre();
    const corps = { shop: st.shop, semaine: d.semaine.suivante.du, reponses: { [e.cle]: { texte: e.texte, cible: c === '' ? null : Number(c) } } };
    fetch(st.api + '/dashboard/briefing/defis', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, credentials: 'same-origin', body: JSON.stringify(corps) })
      .then(r => r.json().catch(() => ({})).then(j => r.ok && j && j.ok ? j : Promise.reject(new Error((j && (j.error || j.message)) || ('HTTP ' + r.status)))))
      .then(() => { if (st.edit === e) { st.edit = null; } charger(); })
      .catch(x => { e.occupe = false; e.err = (x && x.message) || 'enregistrement impossible'; if (st.edit === e) { rendre(); } });   // le texte tapé reste
  }
  function defis(d) {
    const D = d.defis, ns = isoN(d.semaine.iso), nn = isoN(d.semaine.suivante.iso);
    const tete = question('cible', 'Nos défis de la semaine ' + nn, '<span class="rep m">on fait le point lundi prochain</span>');
    if (!Array.isArray(D)) { return `<div class="brf-bloc">${tete}<div>${motIndispo(D)}</div></div>`; }
    const ok = ecrivable(d);
    return `<div class="brf-bloc">${tete}<div class="brf-defis" style="--brf-n:${Math.max(1, Math.min(4, D.length))}">${D.map(q => defi(q, ns, ok)).join('')}</div></div>`;
  }

  function feuille(d) {
    if (!d) {
      return `<div class="brf-feuille"><div class="brf-attente">${st.err ? 'Le briefing n’a pas pu être lu.' : 'Lecture du briefing de la semaine…'}</div></div>`;
    }
    const mag = (d.entete && d.entete.magasin) || st.nomShop;
    return `<div class="brf-feuille${st.edit ? ' brf-edite' : ''}">${entete(d)}${mot(d)}${chiffres(d)}
      <div class="brf-rang">${trafic(d)}${clients(d)}</div>
      ${vendeuses(d)}${defis(d)}
      <div class="brf-pied"><span>${esc(mag)} · briefing du lundi ${dateLongue(d.semaine.suivante.du)} · chiffres du Cockpit (caisse TF Buddy) et de Google</span><span>Page 1 / 1</span></div></div>`;
  }

  /* --- la barre d'outils ------------------------------------------------------------------------------------ */
  function barre(d) {
    const P = (d && d.permises) || [], i = P.indexOf(st.date);
    const opt = P.map(l => {
      const f = new Date(l + 'T12:00:00'); f.setDate(f.getDate() + 6);
      const au = f.getFullYear() + '-' + String(f.getMonth() + 1).padStart(2, '0') + '-' + String(f.getDate()).padStart(2, '0');
      const a = jma(l), b = jma(au);
      return `<option value="${l}"${l === st.date ? ' selected' : ''}>S${semaineIso(l)} · ${a.j} ${MOIS_C[a.m]} – ${b.j} ${MOIS_C[b.m]} ${b.a}</option>`;
    }).join('');
    return `<div class="brf-barre">
      <div class="brf-sem"><button type="button" class="btn btn--sm btn--icon" data-brfpas="1" title="La semaine d’avant" aria-label="La semaine d’avant"${i < 0 || i >= P.length - 1 ? ' disabled' : ''}>${svg(I.gauche)}</button>
      <select data-brfsem="1" aria-label="La semaine du briefing"${P.length ? '' : ' disabled'}>${opt}</select>
      <button type="button" class="btn btn--sm btn--icon" data-brfpas="-1" title="La semaine suivante" aria-label="La semaine suivante"${i <= 0 ? ' disabled' : ''}>${svg(I.droite)}</button></div>
      <span class="brf-etat">${st.charge ? 'Lecture…' : ''}</span><span class="brf-esp"></span>
      <button type="button" class="btn btn--sm" data-brfpresenter="1"${d ? '' : ' disabled'}>${svg(I.presenter)}Présenter</button>
      <button type="button" class="btn btn--sm btn--primary" data-brfimprimer="1"${d ? '' : ' disabled'}>${svg(I.imprimer)}Imprimer A4</button></div>`;
  }
  /** Le numéro ISO de la semaine d'un lundi. */
  function semaineIso(l) {
    const d = new Date(l + 'T12:00:00'); d.setDate(d.getDate() + 3);   // le jeudi
    const j1 = new Date(d.getFullYear(), 0, 4, 12);
    return 1 + Math.round(((d - j1) / 864e5 - 3 + ((j1.getDay() + 6) % 7)) / 7);
  }

  function presenter() {
    if (document.fullscreenElement) { document.exitFullscreen().catch(() => {}); return; }
    if (st.el && st.el.requestFullscreen) { st.el.requestFullscreen().catch(() => {}); }
  }
  /** En plein écran, la feuille prend toute la hauteur (ou la largeur). */
  function zoomer() {
    if (!st.el) { return; }
    if (document.fullscreenElement !== st.el) { st.el.style.removeProperty('--brf-zoom'); return; }
    const z = Math.min(window.innerWidth / 794, window.innerHeight / 1123) * 0.97;
    st.el.style.setProperty('--brf-zoom', z.toFixed(3));
  }
  document.addEventListener('fullscreenchange', zoomer);
  window.addEventListener('resize', zoomer);
  document.addEventListener('keydown', ev => {
    if (ev.key === 'Escape' && st.edit && st.el && st.el.isConnected && !st.edit.occupe) { ev.stopPropagation(); fermer(); }
  }, true);
  if (document.fonts && document.fonts.ready) { document.fonts.ready.then(() => ajuster()); }

  function brancher() {
    const el = st.el;
    el.querySelectorAll('[data-brfpas]').forEach(b => b.addEventListener('click', () => {
      const P = (st.data && st.data.permises) || [], i = P.indexOf(st.date) + Number(b.getAttribute('data-brfpas'));
      if (i >= 0 && i < P.length) { st.date = P[i]; st.edit = null; charger(); }
    }));
    const s = el.querySelector('[data-brfsem]');
    if (s) { s.addEventListener('change', () => { st.date = s.value; st.edit = null; charger(); }); }
    const p = el.querySelector('[data-brfimprimer]');
    if (p) { p.addEventListener('click', () => window.print()); }
    const f = el.querySelector('[data-brfpresenter]');
    if (f) { f.addEventListener('click', presenter); }
    el.querySelectorAll('[data-brfecrire]').forEach(b => b.addEventListener('click', () => ouvrir(b.getAttribute('data-brfecrire'))));
    el.querySelectorAll('[data-brfform]').forEach(fm => {
      const t = fm.querySelector('textarea'), c = fm.querySelector('input[name="cible"]'), n = fm.querySelector('[data-brfn]');
      t.addEventListener('input', () => { st.edit.texte = t.value; n.textContent = String(t.value.length); });
      c.addEventListener('input', () => { st.edit.cible = c.value; });
      fm.addEventListener('submit', ev => { ev.preventDefault(); enregistrer(); });
      fm.querySelector('[data-brfannuler]').addEventListener('click', fermer);
    });
  }

  /**
   * La feuille tient sur une page A4 : si elle déborde (avis longs, beaucoup de vendeuses, défis bavards), elle se serre
   * par étapes — les avis sur deux lignes, puis les défis sur deux lignes et le tableau resserré, puis les dernières vendeuses comptées sous le
   * tableau au lieu d'être listées (trois au moins). Mesurée à l'écran : la feuille a les mêmes mesures à l'impression.
   */
  function ajuster() {
    const F = st.el && st.el.querySelector('.brf-feuille');
    if (!F || !F.clientHeight || !st.data) { return; }
    const deborde = () => F.scrollHeight > F.clientHeight;
    const rangs = [...F.querySelectorAll('.brf-vend tbody tr')], autres = F.querySelector('.brf-autres');
    const ed = F.querySelector('.brf-edit');
    if (ed) { ed.hidden = true; }   // la saisie flotte au-dessus de la feuille : elle ne compte pas dans la mesure
    try { serrer(F, rangs, autres, deborde); } finally { if (ed) { ed.hidden = false; } }
  }
  function serrer(F, rangs, autres, deborde) {
    F.classList.remove('brf-serre1', 'brf-serre2');
    rangs.forEach(t => { t.hidden = false; });
    if (autres) { autres.hidden = true; }
    if (!deborde()) { return; }
    F.classList.add('brf-serre1');
    if (!deborde()) { return; }
    F.classList.add('brf-serre2');
    // les dernières d'abord ; jamais la Top de la semaine
    const cachables = rangs.filter(t => !t.hasAttribute('data-top'));
    let montrees = rangs.length, reste = 0;
    while (deborde() && montrees > VENDEUSES_MIN && cachables.length) {
      cachables.pop().hidden = true; montrees--; reste++;
      if (autres) { autres.hidden = false; autres.textContent = 'et ' + reste + ' autre' + (reste > 1 ? 's' : '') + ' vendeuse' + (reste > 1 ? 's' : '') + ' cette semaine'; }
    }
  }

  function rendre() {
    if (!st.el) { return; }
    const d = st.data;
    st.el.innerHTML = barre(d) + (st.err ? `<div class="brf-err">Le briefing n’a pas pu être lu : ${esc(st.err)}</div>` : '') + `<div class="brf-cadre">${feuille(d)}</div>`;
    brancher();
    ajuster();
  }

  window.DashBriefing = {
    /** L'élément du module pour ce magasin, gardé d'un rendu du dashboard à l'autre. */
    racine(shop, o) {
      o = o || {};
      if (o.apiBase) { st.api = o.apiBase; }
      if (o.nomShop) { st.nomShop = o.nomShop; }
      if (o.aller) { st.aller = o.aller; }
      if (!st.el || String(st.shop) !== String(shop)) {
        st.shop = String(shop); st.el = document.createElement('div'); st.el.className = 'brf-racine';
        Object.assign(st, { data: null, err: null, date: null });
        charger();
      } else {
        requestAnimationFrame(ajuster);   // rendue hors de la page (une autre vue affichée) : mesurée à son retour
      }
      return st.el;
    },
    /** Relit la semaine affichée. */
    relire() { if (st.el) { charger(); } },
  };
})();
