/* Maquette « Caisse » (module 2 du transfert de TF Buddy, 03/12/2026) : posée sur le vrai dashboard par capturer.cjs.
 * RÉEL, magasin 3 (Gosselies), lu le 03/12/2026 : les tickets des 30/11, 01/12 et 02/12 (heure, montant, remise, sur
 * place ou à emporter, client pro, facture requise, paiement différé, chaque ligne), dans tickets-gosselies.json
 * (GET /ventes/tickets du cockpit, qui lit /shops/3/transactions de TF Buddy) ; les paires de tickets semblables du
 * Contrôle sont calculées sur ces tickets, comme TF Buddy (même minute ou 3 minutes au plus).
 * FICTIF (dit dans le LISEZMOI) : le numéro des tickets, le mode de paiement, la caisse et la personne, le nom du client,
 * les corrections, le statut des alertes. */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf = (n, d) => Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 });
  const fE = n => n == null ? '—' : nf(n, 2) + ' €';
  const fD = s => s.slice(8, 10) + '/' + s.slice(5, 7);
  const JOURS = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
  const fJ = s => JOURS[new Date(s + 'T12:00').getDay()] + ' ' + fD(s);
  const ico = d => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"></path></svg>`;
  const ICO_CAISSE = 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3';
  const ONGLETS = [['tickets', 'Tickets'], ['corrections', 'Corrections'], ['controle', 'Contrôle']];
  const JOUR = '2026-12-02';
  const D = { jours: {}, paires: [] };

  /* --- Ce qui est fictif, tiré du numéro du ticket (toujours le même d'une capture à l'autre) ------------------- */
  const paiement = t => t.differe ? 'différé' : (t.id % 3 === 0 ? 'espèces' : 'carte');
  const caisse = t => t.id % 2 ? 'Caisse 1' : 'Caisse 2';
  const personne = t => (t.h < '11:00' ? 'Julie' : t.h < '15:00' ? 'Nadia' : 'Sarah');
  const CLIENTS = ['Bureau Delta SRL', 'Cabinet Moreau', 'Garage Lambert'];

  function donnees() {
    const J = (window.__MA_TICKETS || {}).jours || {};
    Object.keys(J).forEach(d => { D.jours[d] = J[d].map((t, i) => Object.assign({ jour: d, n: i + 1 }, t)); });
    D.paires = [];
    const mn = h => +h.slice(0, 2) * 60 + +h.slice(3, 5);
    const prod = t => { const c = {}; t.l.forEach(l => { c[l[0]] = (c[l[0]] || 0) + l[1]; }); return c; };
    Object.keys(D.jours).sort().forEach(d => {
      const T = D.jours[d];
      T.forEach((a, i) => { for (let j = i + 1; j < T.length; j++) {
        const b = T[j]; if (mn(b.h) - mn(a.h) > 3) { break; }
        const pa = prod(a), pb = prod(b), ka = Object.keys(pa), kb = Object.keys(pb);
        if (!ka.length || !kb.length) { continue; }
        const communs = ka.filter(k => k in pb), diff = ka.length + kb.length - 2 * communs.length;
        let type = null;
        if (diff === 0) { type = ka.every(k => pa[k] === pb[k]) ? 'exact' : 'qte'; } else if (diff === 1 && communs.length >= 1) { type = 'un'; }
        if (type) { D.paires.push({ jour: d, a, b, type, ecart: mn(b.h) - mn(a.h), pa, pb }); }
      } });
    });
    // Le statut (FICTIF) : les jours d'avant ont été vus ; ceux du 02/12 sont nouveaux.
    const T0 = D.jours[JOUR] || [];
    D.ouvert = T0.find(t => t.h >= '12:58' && t.l.length >= 3 && !t.client) || T0.find(t => t.l.length >= 3);
    const c = T0.find(t => t.h >= '12:58' && t.l.length >= 2 && !t.client && t !== D.ouvert); D.corrige = c ? c.id : null;
    D.paires.forEach((p, i) => { p.statut = p.jour === JOUR ? 'nouveau' : (i % 4 === 1 ? 'verifiee' : 'fausse'); });
    return { tickets: Object.values(D.jours).reduce((s, T) => s + T.length, 0), paires: D.paires.length, nouvelles: D.paires.filter(p => p.statut === 'nouveau').length };
  }

  /* --- Le cadre : le rail (Les chiffres, avec Caisse), le titre, les onglets ---------------------------------- */
  function rail() {
    const r = document.getElementById('db-rail'); if (!r) { return; }
    const g = [...r.querySelectorAll('.sidebar__group')].find(x => /Les chiffres/.test((x.querySelector('.db-rg-l') || {}).textContent || ''));
    if (!g) { return; }
    r.querySelectorAll('.sidebar__item.is-active').forEach(b => { b.classList.remove('is-active'); b.removeAttribute('aria-current'); });
    const tete = g.querySelector('.db-rg'); g.classList.remove('db-rg-ferme'); tete.setAttribute('aria-expanded', 'true');
    [...tete.querySelectorAll('.db-rg-n')].forEach(n => n.remove());
    const items = [...g.querySelectorAll('.sidebar__item')].filter(b => !b.querySelector('.ma-neuf')).map(b => b.outerHTML);
    const n = D.paires.filter(p => p.statut === 'nouveau').length;
    const caisseBtn = `<button type="button" class="sidebar__item is-active">${ico(ICO_CAISSE)}<span class="sidebar__item-label ma-neuf">Caisse</span>${n ? `<span class="sidebar__count ma-cpt">${n}</span>` : ''}</button>`;
    // Caisse se range après Année, avant Trésorerie.
    const i = items.findIndex(h => /Trésorerie/.test(h));
    items.splice(i < 0 ? items.length : i, 0, caisseBtn);
    g.innerHTML = tete.outerHTML + items.join('');
  }
  function cadre(onglet, corps, outils) {
    rail();
    const dash = document.getElementById('dash'), nav = dash.querySelector('.db-nav');
    const h1 = nav && nav.querySelector('h1'); if (h1) { h1.textContent = 'Caisse'; }
    [...dash.children].forEach(c => { if (c !== nav) { c.remove(); } });
    document.querySelectorAll('.ma-voile').forEach(x => x.remove());
    dash.insertAdjacentHTML('beforeend', `<div class="ma"><div class="ma-tete"><nav class="page-tabs ma-tabs">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === onglet ? ' is-on' : ''}">${l}</button>`).join('')}</nav>${outils ? `<div class="ma-outils">${outils}</div>` : ''}</div>${corps}</div>`);
    window.scrollTo(0, 0);
  }
  const carte = (h, cls) => `<section class="card table-card ma-carte${cls ? ' ' + cls : ''}"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="ma-res">${h}</p>`;
  const seg = (L, on) => `<div class="seg ma-seg">${L.map(([k, l]) => `<button type="button" class="${k === on ? 'is-on' : ''}">${l}</button>`).join('')}</div>`;
  const champ = (lab, val, cls) => `<label class="field ma-champ${cls ? ' ' + cls : ''}">${lab}<span class="ma-in">${val}</span></label>`;
  const jourBarre = d => `<span class="ma-jour"><button class="btn btn--ghost btn--sm">‹</button><span class="ma-in">${fJ(d)}</span><button class="btn btn--ghost btn--sm">›</button></span>`;

  /* --- Tickets ----------------------------------------------------------------------------------------------- */
  const SVC = s => s === 0 ? 'sur place' : 'à emporter';
  function client(t) { return t.client ? CLIENTS[0] : ''; }
  function lignesTicket(t) {
    return `<table class="ma-mini"><thead><tr><th>Produit</th><th class="num">Prix</th><th class="num">Qté</th><th class="num">Remise</th><th class="num">Total</th></tr></thead><tbody>${t.l.map(l => `<tr><td>${esc(l[0])}</td><td class="num">${fE(l[2])}</td><td class="num">${nf(l[1])}</td><td class="num">${l[3] ? '<span class="ma-att">− ' + fE(l[3]) + '</span>' : '—'}</td><td class="num">${fE(l[4])}</td></tr>`).join('')}</tbody></table>`;
  }
  function ligneTicket(t, ouvert) {
    const cl = client(t), corrige = t.id === D.corrige;
    const tr = `<tr class="${ouvert ? 'ma-ouv' : ''}"><td>${t.h}</td><td>n° ${t.n}</td><td class="num">${fE(t.total)}${t.remise ? `<span class="sub ma-att">dont − ${fE(t.remise)} de remise</span>` : ''}</td><td>${paiement(t) === 'différé' ? '<span class="ma-att">différé</span>' : paiement(t)}</td><td>${SVC(t.svc)}</td>
      <td>${cl ? esc(cl) + '<span class="sub">entreprise</span>' : '<button class="linklike ma-faible">rattacher</button>'}</td><td>${t.facture ? '<span class="ma-ok">à facturer</span>' : '<span class="ma-faible">—</span>'}</td><td>${corrige ? '<span class="ma-bleu">corrigé</span>' : ''}</td><td class="ma-act"><button class="linklike">${ouvert ? 'fermer' : 'détail'}</button></td></tr>`;
    if (!ouvert) { return tr; }
    const bloque = t.facture || t.differe;
    return tr + `<tr class="ma-det"><td colspan="9">${lignesTicket(t)}
      <div class="ma-fin ma-sous"><span class="ma-aide">${caisse(t)} · ${personne(t)} · ${t.l.length} ligne${t.l.length > 1 ? 's' : ''}</span><span style="flex:1"></span>
        <button class="linklike">reçu PDF</button><button class="linklike">remarque</button>${t.client ? '' : '<button class="linklike">rattacher à un client</button>'}
        ${bloque ? '<span class="ma-aide">facturé ou différé : se corrige par une note de crédit (Factures)</span>' : '<button class="btn btn--sm">Corriger le ticket</button>'}</div></td></tr>`;
  }
  function tickets(ouvrir) {
    const T = D.jours[JOUR], tot = T.reduce((s, t) => s + t.total, 0);
    const nCl = T.filter(t => t.client).length, nFa = T.filter(t => t.facture).length, nDi = T.filter(t => t.differe).length, nRe = T.filter(t => t.remise > 0).length;
    const esp = T.filter(t => paiement(t) === 'espèces').reduce((s, t) => s + t.total, 0);
    // Le coup de feu de midi : là où sont les tickets pro et les paires semblables du jour.
    const V = T.filter(t => t.h >= '12:58' && t.h <= '13:09');
    const corps = V.map(t => ligneTicket(t, t.id === ouvrir)).join('');
    const av = T.filter(t => t.h < '12:58').length, ap = T.filter(t => t.h > '13:09').length;
    cadre('tickets', resume(`<b>${T.length} tickets</b> · ${fE(tot)} TTC · panier moyen ${fE(tot / T.length)} · espèces ${fE(esp)}, carte ${fE(tot - esp - T.filter(t => t.differe).reduce((s, t) => s + t.total, 0))}, différé ${fE(T.filter(t => t.differe).reduce((s, t) => s + t.total, 0))}.`)
      + carte(`<table><thead><tr><th>Heure</th><th>Ticket</th><th class="num">Montant TTC</th><th>Paiement</th><th>Service</th><th>Client</th><th>Facture</th><th></th><th></th></tr></thead><tbody>
        <tr><td colspan="9" class="ma-plus">↑ ${av} tickets plus tôt (06:03 …)</td></tr>${corps}<tr><td colspan="9" class="ma-plus">↓ ${ap} tickets plus tard</td></tr></tbody></table>`)
      + `<p class="ma-pied">Un ticket se rattache à un client (pour le facturer) tant qu’il n’est pas facturé. Corriger, c’est rendre une partie du ticket : il reste tel quel, la correction s’ajoute à côté, avec son PDF.</p>`,
      `${jourBarre(JOUR)}<input class="input ma-q" placeholder="N° de ticket ou montant">${seg([['tous', 'Tous ' + T.length], ['cl', 'Clients ' + nCl], ['fa', 'À facturer ' + nFa], ['di', 'Différés ' + nDi], ['re', 'Remises ' + nRe]], 'tous')}`);
  }
  function ticketOuvert() { tickets(D.ouvert.id); }
  function rattacher() {
    ticketOuvert();
    const t = D.ouvert;
    document.body.insertAdjacentHTML('beforeend', `<div class="confirm ma-voile"><div class="confirm__box card ma-fen"><h3>Rattacher le ticket n° ${t.n} à un client</h3>
      <p class="ma-aide">${fJ(JOUR)} à ${t.h} · ${fE(t.total)}. Le client apparaît sur le ticket et, s’il faut une facture, dans Factures › À facturer.</p>
      ${seg([['pro', 'Entreprise'], ['part', 'Particulier']], 'pro')}
      <input class="input" value="del" aria-label="Rechercher un client">
      <div class="ma-choix"><button class="ma-on">Bureau Delta SRL<span>BE 0712.345.678 · 14 tickets en 2026</span></button><button>Fiduciaire Delcourt SRL<span>BE 0798.111.222 · 3 tickets en 2026</span></button></div>
      <label class="ma-case"><span class="ma-coche on"></span>Facture requise pour ce ticket</label>
      <div class="confirm__actions"><button class="btn btn--ghost">Annuler</button><button class="btn btn--primary">Rattacher</button></div></div></div>`);
  }

  /* --- Corrections ------------------------------------------------------------------------------------------- */
  function corriger() {
    const t = D.ouvert;
    const rend = t.l.map((l, i) => i === 0 ? 1 : 0);
    const val = t.l.reduce((s, l, i) => s + rend[i] * (l[1] ? l[4] / l[1] : 0), 0);
    const corps = t.l.map((l, i) => `<tr><td>${esc(l[0])}</td><td class="num">${fE(l[1] ? l[4] / l[1] : l[2])}</td><td class="num">${nf(l[1])}</td><td class="num ma-faible">0</td>
      <td class="num"><span class="ma-qte"><button>−</button><b>${rend[i]}</b><button>+</button></span></td><td class="num">${rend[i] ? '− ' + fE(rend[i] * l[4] / l[1]) : '—'}</td></tr>`).join('');
    cadre('corrections', `<div class="ma-barre"><span class="ma-retour">‹ Tickets</span><b class="ma-titre2">Corriger le ticket n° ${t.n}</b><span class="ma-aide">${fJ(JOUR)} à ${t.h} · ${caisse(t)} · ${personne(t)} · payé ${paiement(t)} · ${fE(t.total)}</span></div>`
      + carte(`<table><thead><tr><th>Produit</th><th class="num">Prix payé</th><th class="num">Vendu</th><th class="num">Déjà rendu</th><th class="num">À rendre</th><th class="num">Valeur</th></tr></thead><tbody>${corps}
        <tr class="ma-tot"><td colspan="5"><b>À rembourser</b></td><td class="num"><b>− ${fE(val)}</b></td></tr></tbody></table>`)
      + `<div class="ma-2"><section class="card ma-form">
          <div class="ma-f"><div class="ma-lab">Motif</div><div class="input ma-faux">Sandwich tombé à la remise, refait et rendu au client.</div></div>
          <div class="ma-f"><div class="ma-lab">Rembourser en</div>${seg([['esp', 'Espèces'], ['carte', 'Carte'], ['web', 'Webshop']], paiement(t) === 'espèces' ? 'esp' : 'carte')}</div>
          <div class="ma-f"><div class="ma-lab">Le produit</div>${seg([['rebut', 'Mis au rebut'], ['garde', 'Le client le garde'], ['stock', 'Remis en stock']], 'rebut')}</div></section>
        <p class="ma-res">Le ticket ne change pas : la correction s’ajoute, avec son numéro et son PDF, et le chiffre du jour baisse d’autant. Un ticket facturé, à facturer ou en paiement différé ne se corrige pas ici (une note de crédit, dans Factures).</p></div>`
      + `<div class="ma-fin"><span style="flex:1"></span><button class="btn btn--ghost">Annuler</button><button class="btn btn--primary">Enregistrer la correction · − ${fE(val)}</button></div>`);
  }
  function corrections() {
    const pick = (d, h) => D.jours[d].find(t => t.h >= h && t.l.length >= 2 && !t.client) || D.jours[d][0];
    const C = [
      { n: 'COR-3-2026-0014', le: '2026-12-02 13:22', t: D.jours[JOUR].find(t => t.id === D.corrige) || pick('2026-12-02', '12:58'), par: 'Nadia', m: 5.2, en: 'carte', st: 'réglée', motif: 'Sandwich tombé à la remise' },
      { n: 'COR-3-2026-0013', le: '2026-12-01 16:05', t: pick('2026-12-01', '15:40'), par: 'Sarah', m: 2.9, en: 'espèces', st: 'réglée', motif: 'Cougnou compté deux fois' },
      { n: 'COR-3-2026-0012', le: '2026-12-01 09:12', t: pick('2026-11-30', '10:00'), par: 'Julie', m: 6.2, en: 'carte', st: 'annulée', motif: 'Erreur de ticket : correction refaite' },
      { n: 'COR-3-2026-0011', le: '2026-12-01 08:47', t: pick('2026-11-30', '11:30'), par: 'Julie', m: 3.1, en: 'espèces', st: 'réglée', motif: 'Pain doré rassis, remboursé' },
    ];
    const corps = C.map(c => `<tr><td>${esc(c.n)}<span class="sub">${esc(c.motif)}</span></td><td>${fD(c.le.slice(0, 10))} ${c.le.slice(11)}</td><td>n° ${c.t.n} du ${fD(c.t.jour)}<span class="sub">${c.t.h} · ${fE(c.t.total)}</span></td><td>${c.par}</td><td class="num">− ${fE(c.m)}</td><td>${c.en}</td>
      <td class="${c.st === 'annulée' ? 'ma-faible' : 'ma-ok'}">${c.st}</td><td class="ma-act"><button class="linklike">PDF</button>${c.st === 'réglée' ? '<button class="linklike">annuler</button>' : ''}</td></tr>`).join('');
    const reg = C.filter(c => c.st === 'réglée');
    cadre('corrections', resume(`<b>${reg.length} corrections réglées</b> ce mois-ci · − ${fE(reg.reduce((s, c) => s + c.m, 0))} rendus (espèces ${fE(reg.filter(c => c.en === 'espèces').reduce((s, c) => s + c.m, 0))}, carte ${fE(reg.filter(c => c.en === 'carte').reduce((s, c) => s + c.m, 0))}). Une correction se fait depuis un ticket (Tickets › détail › Corriger) ; l’annuler remet le ticket comme avant.`)
      + carte(`<table><thead><tr><th>Correction</th><th>Faite le</th><th>Ticket d’origine</th><th>Par</th><th class="num">Montant</th><th>Rendu en</th><th>Statut</th><th></th></tr></thead><tbody>${corps}</tbody></table>`),
      `${champ('Mois', 'décembre 2026 ▾')}<input class="input ma-q" placeholder="N° de ticket">${seg([['tout', 'Toutes'], ['reg', 'Réglées'], ['ann', 'Annulées']], 'tout')}`);
  }

  /* --- Contrôle ---------------------------------------------------------------------------------------------- */
  const TYPE = { exact: 'mêmes produits, mêmes quantités', qte: 'mêmes produits, autres quantités', un: 'un produit de différence' };
  const STATUT = { nouveau: ['à vérifier', 'ma-att'], verifiee: ['vérifiée', 'ma-ok'], fausse: ['fausse alerte', 'ma-faible'], confirmee: ['confirmée', 'ma-ko'] };
  const resumeP = p => { const k = Object.keys(p); return k.length === 1 ? `${nf(p[k[0]])} × ${esc(k[0])}` : `${k.length} produits`; };
  function controle(ouvrir) {
    const P = D.paires.slice().sort((x, y) => (x.jour < y.jour) - (x.jour > y.jour) || (x.a.h < y.a.h ? -1 : 1));
    const tickets = Object.values(D.jours).reduce((s, T) => s + T.length, 0);
    const nv = P.filter(p => p.statut === 'nouveau').length;
    const pm = P.filter(p => paiement(p.a) !== paiement(p.b)).length;
    const corps = P.map((p, i) => {
      const s = STATUT[p.statut], o = i === ouvrir;
      const tr = `<tr class="${o ? 'ma-ouv' : ''}"><td>${fD(p.jour)}</td><td>${TYPE[p.type]}<span class="sub">${resumeP(p.pa)}</span></td>
        <td>n° ${p.a.n} · ${p.a.h}<span class="sub">${fE(p.a.total)} · ${paiement(p.a)}</span></td><td>n° ${p.b.n} · ${p.b.h}<span class="sub">${fE(p.b.total)} · <span class="${paiement(p.a) !== paiement(p.b) ? 'ma-ko' : ''}">${paiement(p.b)}</span></span></td>
        <td class="num">${p.ecart ? p.ecart + ' min' : 'même minute'}</td><td>${personne(p.a)}<span class="sub">${caisse(p.a)}</span></td><td class="${s[1]}">${s[0]}</td><td class="ma-act"><button class="linklike">${o ? 'fermer' : 'comparer'}</button></td></tr>`;
      if (!o) { return tr; }
      const noms = [...new Set(Object.keys(p.pa).concat(Object.keys(p.pb)))].sort();
      const cmp = noms.map(k => { const qa = p.pa[k] || 0, qb = p.pb[k] || 0, cl = qa === qb ? '' : (qa && qb ? 'ma-att' : 'ma-ko');
        return `<tr><td>${esc(k)}</td><td class="num">${qa || '—'}</td><td class="num ${cl}">${qb || '—'}</td><td class="${cl || 'ma-faible'}">${qa === qb ? 'pareil' : !qa ? 'en plus' : !qb ? 'en moins' : 'autre quantité'}</td></tr>`; }).join('');
      return tr + `<tr class="ma-det"><td colspan="8"><table class="ma-mini"><thead><tr><th>Produit</th><th class="num">n° ${p.a.n}</th><th class="num">n° ${p.b.n}</th><th></th></tr></thead><tbody>${cmp}</tbody></table>
        <div class="ma-fin ma-sous"><span class="ma-aide">Les deux tickets ont été encaissés à ${p.ecart ? p.ecart + ' minute' + (p.ecart > 1 ? 's' : '') : 'moins d’une minute'} d’écart, ${caisse(p.a) === caisse(p.b) ? 'à la même caisse' : 'à deux caisses'}. Deux clients qui prennent le même sandwich, ou un ticket refait ?</span>
        <span class="ma-btns"><button class="linklike">voir les tickets</button><button class="btn btn--ghost btn--sm">Fausse alerte</button><button class="btn btn--ghost btn--sm">Vérifiée</button><button class="btn btn--sm">Confirmer</button></span></div></td></tr>`;
    }).join('');
    cadre('controle', `<div class="ma-barre">${champ('Du', fJ('2026-11-30'))}${champ('au', fJ(JOUR))}${champ('Fenêtre', '3 minutes')}<button class="btn btn--sm">Analyser</button><span class="ma-aide">TF Buddy cherche les tickets semblables encaissés à quelques minutes d’écart. Une alerte demande une vérification, elle ne prouve rien.</span></div>`
      + resume(`<b>${P.length} paires</b> sur ${tickets} tickets en 3 jours, <span class="ma-att">${nv} à vérifier</span>. Le plus suspect : les mêmes produits payés autrement (espèces contre carte). La plupart sont des sandwichs ou du pain au coup de feu de midi : deux clients à la suite.`)
      + carte(`<table><thead><tr><th>Jour</th><th>Ressemblance</th><th>Premier ticket</th><th>Second ticket</th><th class="num">Écart</th><th>Par</th><th>Statut</th><th></th></tr></thead><tbody>${corps}</tbody></table>`),
      `${seg([['av', 'À vérifier ' + nv], ['tout', 'Toutes ' + P.length], ['pm', 'Paiement différent ' + pm]], 'tout')}<button class="linklike">rapport PDF</button>`);
  }
  function controleOuvert() {
    const P = D.paires.slice().sort((x, y) => (x.jour < y.jour) - (x.jour > y.jour) || (x.a.h < y.a.h ? -1 : 1));
    let i = P.findIndex(p => p.statut === 'nouveau' && p.type === 'qte'); if (i < 0) { i = P.findIndex(p => p.statut === 'nouveau'); }
    controle(i);
  }

  window.MA = { donnees, tickets: () => tickets(null), ticketOuvert, rattacher, corriger, corrections, controle: () => controle(-1), controleOuvert };
})();
