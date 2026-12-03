/* Maquette « Achats » (module 1 du transfert de TF Buddy, 03/12/2026) : posée sur le vrai dashboard par capturer.cjs.
 * Les données RÉELLES du magasin 3 (Gosselies), lues au moment de la capture :
 *   - les matières, leurs fournisseurs et leur prix unitaire, les livraisons : /fournisseurs/reclamation-refs?shop=3 ;
 *   - le stock et les minimums par jour, le dernier inventaire : /ventes/stock?shop=3 (TF Buddy, material-inventory) ;
 *   - les demandes d'achat : demandes-gosselies.json (TF Buddy, material-requisitions, lu le 03/12/2026) ;
 *   - les réclamations hors produit (motif delivery_issue) : /fournisseurs/reclamations?shop=3&mois=12.
 * FICTIF (dit dans le LISEZMOI) : les emballages, les dates de prix et les changements à venir, les conditions des
 * fournisseurs, les commandes en cours sauf celle de SLFood, les lignes et quantités d'une commande, les valeurs des
 * commandes reçues, les comptages de l'inventaire, l'historique des inventaires sauf le dernier, les motifs hors produit. */
(function () {
  'use strict';
  const API = '../api/cockpit';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf = (n, d) => Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 });
  const fE = (n, d) => n == null ? '—' : nf(n, d == null ? 2 : d) + ' €';
  const fQ = n => n == null ? '—' : (Math.abs(n - Math.round(n)) < 0.005 ? nf(Math.round(n)) : nf(n, 2));
  const fD = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) : '';
  const fDA = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) : '';
  const norm = s => String(s || '').trim().toLowerCase();
  const ico = d => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"></path></svg>`;
  const ICO = {
    matiere: 'M4 7l8-4 8 4v10l-8 4-8-4zM4 7l8 4 8-4M12 11v10',
    cmdfour: 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2 2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2M9 14l2 2 4-4',
    stock: 'M3 3h18v4H3zM5 7v14h14V7M10 11h4',
    reclam: 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
  };
  const ENTREES = [['matieres', 'Matières', 'matiere'], ['commandes', 'Commandes fournisseurs', 'cmdfour'], ['stock', 'Stock et inventaires', 'stock'], ['reclamations', 'Réclamations', 'reclam']];
  const ONGLETS = {
    matieres: [['matieres', 'Matières'], ['tarifs', 'Tarifs'], ['fournisseurs', 'Fournisseurs']],
    commandes: [['cours', 'En cours'], ['nouvelle', 'Nouvelle commande'], ['recues', 'Reçues'], ['demandes', 'Demandes d’achat']],
    stock: [['stock', 'Stock'], ['inventaire', 'Inventaire'], ['historique', 'Historique']],
    reclamations: [['produits', 'Produits'], ['hors', 'Hors produit']],
  };
  const D = { refs: null, stock: null, demandes: null };
  const F = id => { const f = (D.refs.fournisseurs || []).find(x => String(x.id) === String(id)); return f ? f.nom.trim() : '—'; };
  // Les conditions des fournisseurs (FICTIVES : order-config et delivery-terms ne répondent qu'au compte du magasin).
  const COND = { 'SLFood': ['central', 'mar. · ven.', 48, 250, 'franco dès 500 €', 2], 'Centrale d’achats – Atelier By': ['central', 'lun. · jeu.', 72, 150, 'franco dès 300 €', 1],
    'Bruyerre S.A.': ['libre', 'mer.', 24, 0, '15 € sous 200 €', 1], 'Berdiff s.a.': ['libre', 'ven.', 48, 100, '—', 0], 'Rawette': ['libre', 'mar. · sam.', 24, 0, '—', 2], 'CDT': ['libre', 'lun.', 48, 75, '12 €', 1], 'Aquality': ['libre', '1er lundi du mois', 72, 0, '—', 1] };
  const cond = nom => COND[nom.trim()] || ['libre', '—', 0, 0, '—', 0];

  async function donnees() {
    const lire = p => fetch(API + p, { headers: { Accept: 'application/json' } }).then(r => r.json());
    const [refs, stock, dem, rc] = await Promise.all([lire('/fournisseurs/reclamation-refs?shop=3'), lire('/ventes/stock?shop=3'), window.__MA_DEMANDES ? Promise.resolve(window.__MA_DEMANDES) : Promise.resolve({ demandes: [] }), lire('/fournisseurs/reclamations?shop=3&mois=12')]);
    D.refs = refs; D.stock = stock; D.demandes = dem.demandes || [];
    D.hors = (rc.lignes || []).filter(l => !l.idMatiere || l.motifCode === 'delivery_issue');
    const st = {}; (stock.lignes || []).forEach(l => { st[norm(l.ref)] = l; });
    D.mat = (refs.matieres || []).map(m => Object.assign({}, m, { four: F(m.fournisseur), st: st[norm(m.nom)] || null, cat: (st[norm(m.nom)] || {}).categorie || 'Sans catégorie' }));
    return { matieres: D.mat.length, stock: (stock.lignes || []).length, demandes: D.demandes.length, horsProduit: D.hors.length };
  }

  /* --- Le cadre : le rail (le groupe Achats, ses quatre entrées), le titre, les onglets --------------------------- */
  function rail(actif) {
    const r = document.getElementById('db-rail'); if (!r) { return; }
    const g = [...r.querySelectorAll('.sidebar__group')].find(x => /Achats/.test((x.querySelector('.db-rg-l') || {}).textContent || ''));
    if (!g) { return; }
    r.querySelectorAll('.sidebar__item.is-active').forEach(b => { b.classList.remove('is-active'); b.removeAttribute('aria-current'); });
    const tete = g.querySelector('.db-rg'); g.classList.remove('db-rg-ferme'); tete.setAttribute('aria-expanded', 'true');
    [...tete.querySelectorAll('.db-rg-n')].forEach(n => n.remove());
    g.innerHTML = tete.outerHTML + ENTREES.map(([k, l, i]) => `<button type="button" class="sidebar__item${k === actif ? ' is-active' : ''}">${ico(ICO[i])}<span class="sidebar__item-label${k !== 'reclamations' ? ' ma-neuf' : ''}">${l}</span></button>`).join('');
  }
  function cadre(entree, onglet, corps, outils) {
    rail(entree);
    const dash = document.getElementById('dash'), nav = dash.querySelector('.db-nav');
    const h1 = nav && nav.querySelector('h1'); if (h1) { h1.textContent = ENTREES.find(e => e[0] === entree)[1]; }
    [...dash.children].forEach(c => { if (c !== nav) { c.remove(); } });
    const o = ONGLETS[entree];
    dash.insertAdjacentHTML('beforeend', `<div class="ma"><div class="ma-tete"><nav class="page-tabs ma-tabs">${o.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === onglet ? ' is-on' : ''}">${l}</button>`).join('')}</nav>${outils ? `<div class="ma-outils">${outils}</div>` : ''}</div>${corps}</div>`);
    window.scrollTo(0, 0);
  }
  const carte = (h, cls) => `<section class="card table-card ma-carte${cls ? ' ' + cls : ''}"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="ma-res">${h}</p>`;
  const champ = (lab, val, cls) => `<label class="field ma-champ${cls ? ' ' + cls : ''}">${lab}<span class="ma-in">${val}</span></label>`;

  /* --- Matières ----------------------------------------------------------------------------------------------- */
  function matieres() {
    const par = {}; D.mat.forEach(m => { (par[m.cat] = par[m.cat] || []).push(m); });
    // « Sans catégorie » (une matière que le stock ne connaît pas) se range en dernier.
    const cats = Object.keys(par).sort((a, b) => (a === 'Sans catégorie') - (b === 'Sans catégorie') || par[b].length - par[a].length);
    const ouv = cats.slice(0, 2);
    const ligne = m => `<tr><td>${esc(m.nom)}<span class="sub">SKU ${esc(m.sku)}</span></td><td>${esc(m.four)}</td><td>${cond(m.four)[0] === 'central' ? 'centrale' : 'libre'}</td><td>${esc(m.unite)}</td><td class="num">${fE(m.prix, 4)}</td><td class="num">${m.st ? fQ(m.st.stock) : '—'}</td><td><button class="linklike">recettes</button></td></tr>`;
    const vus = cats.length > 16 ? cats.slice(0, 15).concat(cats.includes('Sans catégorie') ? ['Sans catégorie'] : [cats[15]]) : cats;
    const corps = vus.map(c => ouv.includes(c)
      ? `<tr class="ma-gr"><td colspan="7">▾ ${esc(c)} <span>${par[c].length}</span></td></tr>${par[c].slice(0, 6).map(ligne).join('')}${par[c].length > 6 ? `<tr><td colspan="7" class="ma-plus">${par[c].length - 6} de plus</td></tr>` : ''}`
      : `<tr class="ma-gr ferme"><td colspan="7">▸ ${esc(c)} <span>${par[c].length}</span></td></tr>`).join('');
    cadre('matieres', 'matieres', resume(`<b>${D.mat.length} matières</b> chez ${D.refs.fournisseurs.length} fournisseurs, rangées par catégorie de stock. Le prix est le prix HT de l’emballage divisé par sa quantité.`)
      + carte(`<table><thead><tr><th>Matière</th><th>Fournisseur</th><th>Source</th><th>Unité</th><th class="num">Prix unitaire HT</th><th class="num">En stock</th><th></th></tr></thead><tbody>${corps}</tbody></table>`),
      `<input class="input ma-q" placeholder="Rechercher une matière ou un SKU"><select class="input ma-sel"><option>Tous les fournisseurs</option></select>`);
  }
  function tarifs() {
    const L = D.mat.filter(m => m.prix > 0).slice(0, 14);
    const avenir = { 1: [+0.031, '2027-01-05'], 4: [-0.02, '2026-12-15'], 9: [+0.054, '2027-01-05'] };
    const corps = L.map((m, i) => { const a = avenir[i];
      return `<tr><td>${esc(m.nom)}<span class="sub">SKU ${esc(m.sku)}</span></td><td>${esc(m.four)}</td><td class="num">${fE(m.prix, 4)} <span class="ma-u">/ ${esc(m.unite)}</span></td><td>${i % 3 ? '05/09/2026' : '01/03/2026'}</td>
        <td>${a ? `<span class="${a[0] > 0 ? 'ma-ko' : 'ma-ok'}">${a[0] > 0 ? '+' : '−'} ${nf(Math.abs(a[0]) * 100, 1)} %</span> le ${fD(a[1])} : ${fE(m.prix * (1 + a[0]), 4)}` : '<span class="ma-faible">—</span>'}</td><td><button class="linklike">évolution</button></td></tr>`; }).join('');
    cadre('matieres', 'tarifs', resume('Le calendrier des prix de chaque fournisseur : le prix en vigueur, depuis quand, et ce qui change. <b>3 changements à venir</b>, dont 2 hausses.')
      + carte(`<table><thead><tr><th>Matière</th><th>Fournisseur</th><th class="num">Prix unitaire HT</th><th>Depuis</th><th>À venir</th><th></th></tr></thead><tbody>${corps}</tbody></table>`),
      `<input class="input ma-q" placeholder="Rechercher une matière ou un SKU"><select class="input ma-sel"><option>Tous les fournisseurs</option></select>`);
  }
  function fournisseurs() {
    const n = {}; D.mat.forEach(m => { n[m.four] = (n[m.four] || 0) + 1; });
    const corps = D.refs.fournisseurs.map(f => { const nom = f.nom.trim(), c = cond(nom);
      return `<tr><td>${esc(nom)}</td><td>${c[0] === 'central' ? 'centrale' : 'libre'}</td><td class="num">${n[nom] || 0}</td><td>${esc(c[1])}<span class="sub">commande ${c[2]} h avant</span></td><td class="num">${c[3] ? fE(c[3], 0) : '—'}</td><td>${esc(c[4])}</td><td>${c[5] ? c[5] + ' contact' + (c[5] > 1 ? 's' : '') : '<span class="ma-ko">aucun contact</span>'}</td><td><button class="linklike">tarif PDF</button></td></tr>`; }).join('');
    cadre('matieres', 'fournisseurs', resume('Les fournisseurs du magasin, leurs jours de livraison et leurs conditions. Un fournisseur libre est averti par e-mail : il lui faut un contact.')
      + carte(`<table><thead><tr><th>Fournisseur</th><th>Source</th><th class="num">Matières</th><th>Livraison</th><th class="num">Minimum</th><th>Frais de port</th><th>Contacts</th><th></th></tr></thead><tbody>${corps}</tbody></table>`),
      '<button class="btn btn--sm">Ajouter un fournisseur libre</button>');
  }

  /* --- Commandes fournisseurs ------------------------------------------------------------------------------- */
  function enCours() {
    const t = (D.refs.livraisons || []).find(l => l.statut === 'IN_TRANSIT');
    const L = [
      t ? { f: F(t.fournisseur), cle: t.cle, le: t.le, liv: t.attendue, et: ['En route', 'ma-ok'], v: 1284.6, act: 'Réceptionner' } : null,
      { f: 'Centrale d’achats – Atelier By', cle: 'ORD-3-41F0C2A9D7B3E815', le: '2026-12-02', liv: '2026-12-04', et: ['Acceptée, 2 lignes modifiées', 'ma-att'], v: 412.3, act: 'Réceptionner' },
      { f: 'Bruyerre S.A.', cle: 'ORD-3-8C2D5E0A11B74F92', le: '2026-12-03', liv: '2026-12-10', et: ['Pas encore averti', 'ma-ko'], v: 186.4, act: 'Envoyer l’e-mail' },
    ].filter(Boolean);
    const corps = L.map(o => `<tr><td>${esc(o.f)}<span class="sub">${esc(o.cle)}</span></td><td>${fD(o.le)}</td><td>${fD(o.liv)}</td><td class="${o.et[1]}">${esc(o.et[0])}</td><td class="num">${fE(o.v)}</td><td class="ma-act"><button class="linklike">préparation</button><button class="linklike">PDF</button><button class="btn btn--sm">${o.act}</button></td></tr>`).join('');
    cadre('commandes', 'cours', resume(`<b>${L.length} commandes en cours</b> · ${fE(L.reduce((t2, o) => t2 + o.v, 0))} HT. La première est réelle (SLFood, en route) ; « préparation » montre ce que le fournisseur a changé, le transport et ses documents.`)
      + carte(`<table><thead><tr><th>Fournisseur</th><th>Commandée le</th><th>Livraison</th><th>Chez le fournisseur</th><th class="num">Valeur HT</th><th></th></tr></thead><tbody>${corps}</tbody></table>`)
      + `<p class="ma-pied">Une livraison sans commande (un fournisseur libre, un achat au magasin) : <button class="linklike">saisir une livraison libre</button>. Les réapprovisionnements de SLFood s’ajoutent ici quand il y en a.</p>`,
      '<button class="btn btn--primary btn--sm">Nouvelle commande</button>');
  }
  function nouvelle() {
    // Un minimum de 500 et plus par jour est un chiffre posé pour remplir (999) : il est écarté et signalé, pas commandé.
    const tous = D.mat.filter(m => m.four === 'SLFood' && m.st && m.st.mini > 0), faux = tous.filter(m => m.st.mini >= 500);
    const L = tous.filter(m => m.st.mini < 500).sort((a, b) => b.st.mini - a.st.mini).slice(0, 8);
    const EMB = [6, 12, 4, 6, 10, 1, 6, 12, 8, 6, 4, 12];
    let tot = 0;
    const corps = L.map((m, i) => { const j = 7, besoin = Math.max(0, Math.ceil(m.st.mini * j) - m.st.stock), e = EMB[i % EMB.length], col = Math.ceil(besoin / e), v = col * e * m.prix; tot += v;
      return `<tr><td>${esc(m.nom)}<span class="sub">${esc(m.cat)}</span></td><td class="num">${fQ(m.st.stock)}</td><td class="num">${fQ(m.st.mini)}</td><td class="num">${fQ(besoin)}</td><td class="num">par ${e}</td><td class="num"><span class="ma-qte"><button>−</button><b>${col}</b><button>+</button></span></td><td class="num">${fE(e * m.prix)}</td><td class="num">${fE(v)}</td></tr>`; }).join('');
    const port = tot >= 500 ? 0 : 18;
    cadre('commandes', 'nouvelle', `<div class="ma-barre">${champ('Fournisseur', 'SLFood ▾')}${champ('Livrée le', 'ven. 05/12 ▾', 'ma-w')}${champ('Pour', '7 jours')}${champ('Ventes prévues', '100 %')}<span class="ma-aide">SLFood livre le mardi et le vendredi, commande 48 h avant · minimum 250 € · franco dès 500 €</span></div>`
      + resume(`Ce qu’il faut pour 7 jours : le minimum par jour × 7, moins le stock, arrondi à l’emballage. <span class="ma-att">Le stock de ce magasin est à zéro pour presque toutes les références</span> : le calcul part du minimum.${faux.length ? ` <span class="ma-ko">${faux.length} référence${faux.length > 1 ? 's ont' : ' a'} un minimum de ${fQ(faux[0].st.mini)} par jour</span>, sans doute un chiffre posé pour remplir : écartée${faux.length > 1 ? 's' : ''} du calcul, à corriger dans Stock.` : ''}`)
      + carte(`<table><thead><tr><th>Matière</th><th class="num">Stock</th><th class="num">Minimum / jour</th><th class="num">Besoin 7 j</th><th class="num">Emballage</th><th class="num">Colis</th><th class="num">Prix colis HT</th><th class="num">Valeur HT</th></tr></thead><tbody>${corps}
        <tr class="ma-tot"><td colspan="7">Sous-total · ${L.length} lignes</td><td class="num">${fE(tot)}</td></tr><tr class="ma-tot"><td colspan="7">Frais de port</td><td class="num">${port ? fE(port) : 'offerts'}</td></tr><tr class="ma-tot"><td colspan="7"><b>Total HT</b></td><td class="num"><b>${fE(tot + port)}</b></td></tr></tbody></table>`)
      + `<div class="ma-fin"><button class="linklike">+ ajouter une matière</button><span style="flex:1"></span><button class="btn btn--ghost">Enregistrer comme demande d’achat</button><button class="btn btn--primary">Passer la commande · ${fE(tot + port)}</button></div>`);
  }
  function reception() {
    const t = (D.refs.livraisons || []).find(l => l.statut === 'IN_TRANSIT') || { cle: 'ORD-3-…', le: '2026-11-29', attendue: '2026-12-04', fournisseur: '1' };
    const L = D.mat.filter(m => m.four === 'SLFood' && m.prix > 0).slice(20, 29);
    const liv = [0, 0, -1, 0, 0, 2, 0, -6, 0];
    let tot = 0;
    const corps = L.map((m, i) => { const e = [6, 12, 6, 4, 12, 6, 10, 6, 12][i], c = [4, 2, 3, 6, 2, 5, 1, 6, 2][i], l = Math.max(0, c + liv[i]), pc = e * m.prix; tot += l * pc;
      const d = l - c;
      return `<tr><td>${esc(m.nom)}<span class="sub">SKU ${esc(m.sku)} · par ${e}</span></td><td class="num">${c}</td><td class="num"><span class="ma-qte"><button>−</button><b>${l}</b><button>+</button></span></td><td class="num ${d < 0 ? (l === 0 ? 'ma-ko' : 'ma-att') : d > 0 ? 'ma-bleu' : 'ma-ok'}">${d === 0 ? '✓' : (d > 0 ? '+' : '−') + ' ' + Math.abs(d)}</td><td class="num">${fE(pc)}</td><td class="num">${fE(l * pc)}</td></tr>`; }).join('');
    cadre('commandes', 'cours', `<div class="ma-barre"><span class="ma-retour">‹ En cours</span><b class="ma-titre2">Réception · SLFood · ${esc(t.cle)}</b><span class="ma-aide">commandée le ${fD(t.le)} · attendue le ${fD(t.attendue)}</span><span style="flex:1"></span>${champ('Livrée le', '04/12 à 07:40', 'ma-w')}</div>`
      + carte(`<table><thead><tr><th>Matière</th><th class="num">Commandé</th><th class="num">Livré</th><th class="num">Écart</th><th class="num">Prix colis HT</th><th class="num">Total HT</th></tr></thead><tbody>${corps}<tr class="ma-tot"><td colspan="5"><b>Valeur reçue</b></td><td class="num"><b>${fE(tot)}</b></td></tr></tbody></table>`)
      + `<div class="ma-fin"><span class="ma-aide">Les quantités livrées partent de ce que le fournisseur a expédié. Un écart se réclame ensuite depuis Reçues.</span><span style="flex:1"></span><button class="btn btn--ghost">Retour</button><button class="btn btn--primary">Réceptionner la commande</button></div>`);
  }
  function recues() {
    const L = (D.refs.livraisons || []).filter(l => l.statut !== 'IN_TRANSIT').slice(0, 10);
    const V = [1012.4, 846.1, 1220.9, 488.3, 932.7, 1104.2, 655.8, 978.5, 1190.0, 712.6];
    const corps = L.map((l, i) => `<tr${i === 0 ? ' class="ma-ouv"' : ''}><td>${esc(F(l.fournisseur))}<span class="sub">${esc(l.cle)}</span></td><td>${fDA(l.le)}</td><td class="num">${fE(V[i])}</td><td>${i === 0 ? '<span class="ma-att">1 écart</span>' : '—'}</td><td class="ma-act"><button class="linklike">${i === 0 ? 'replier' : 'détail'}</button><button class="linklike">PDF</button></td></tr>`
      + (i === 0 ? `<tr class="ma-det"><td colspan="5"><table class="ma-mini"><thead><tr><th>Article</th><th class="num">Commandé</th><th class="num">Livré</th><th class="num">Écart</th><th class="num">Total HT</th><th></th></tr></thead><tbody>${D.mat.filter(m => m.four === 'SLFood' && m.prix > 0).slice(40, 44).map((m, j) => `<tr><td>${esc(m.nom)}</td><td class="num">${[4, 2, 6, 3][j]}</td><td class="num">${[4, 2, 5, 3][j]}</td><td class="num ${j === 2 ? 'ma-att' : 'ma-ok'}">${j === 2 ? '− 1' : '✓'}</td><td class="num">${fE([4, 2, 5, 3][j] * 6 * m.prix)}</td><td><button class="linklike">réclamer</button></td></tr>`).join('')}</tbody></table></td></tr>` : '')).join('');
    cadre('commandes', 'recues', resume('Les commandes réceptionnées, la plus récente en haut ; chaque ligne d’une commande se réclame d’ici (Réclamations › Produits, la commande et la matière déjà choisies).')
      + carte(`<table><thead><tr><th>Fournisseur</th><th>Commandée le</th><th class="num">Valeur reçue HT</th><th>Écarts</th><th></th></tr></thead><tbody>${corps}</tbody></table>`),
      '<select class="input ma-sel"><option>Toutes les matières</option></select>');
  }
  function demandes() {
    const L = D.demandes;
    const corps = L.slice(0, 12).map(d => `<tr><td>${fDA(d.le)}<span class="sub">${esc(d.le.slice(11, 16))}</span></td><td>${esc(d.qui)}</td><td>${d.jours} jours dès le ${fD(d.debut)}</td><td class="num">${d.prevision} %</td><td class="num">${d.aCommander}</td><td class="num">${fE(d.valeur, 0)}</td><td class="ma-att">en attente</td><td class="ma-act"><button class="linklike">commander</button><button class="linklike">PDF</button><button class="linklike">clôturer</button></td></tr>`).join('');
    const vieux = L.length ? L[L.length - 1].le : null;
    cadre('commandes', 'demandes', resume(`<span class="ma-att"><b>${L.length} demandes d’achat en attente</b></span>, de ${fDA(vieux)} au ${fDA(L[0] && L[0].le)} : aucune n’a été convertie en commande ni clôturée dans TF Buddy. Une demande est le calcul de « Nouvelle commande » gardé pour plus tard.`)
      + carte(`<table><thead><tr><th>Faite le</th><th>Par</th><th>Période</th><th class="num">Ventes prévues</th><th class="num">Lignes à commander</th><th class="num">Valeur TTC</th><th>Statut</th><th></th></tr></thead><tbody>${corps}${L.length > 12 ? `<tr><td colspan="8" class="ma-plus">${L.length - 12} demandes plus anciennes</td></tr>` : ''}</tbody></table>`),
      '<button class="btn btn--sm">Clôturer celles de plus d’un mois</button>');
  }

  /* --- Stock et inventaires -------------------------------------------------------------------------------- */
  function stock() {
    const S = D.stock, L = S.lignes || [];
    const par = {}; L.filter(l => l.alerte).forEach(l => { (par[l.categorie] = par[l.categorie] || []).push(l); });
    const cats = Object.keys(par).sort((a, b) => par[b].length - par[a].length);
    const ligne = l => `<tr><td>${esc(l.ref)}</td><td class="num ${l.stock <= 0 ? 'ma-ko' : ''}">${fQ(l.stock)} <span class="ma-u">${esc(l.unite)}</span></td><td class="num">${fQ(l.mini)}</td><td class="num">${fQ(l.mini * 7)}</td><td>${fDA(l.modif)}</td><td><button class="linklike">minimum</button></td></tr>`;
    const corps = cats.slice(0, 3).map(c => `<tr class="ma-gr"><td colspan="6">▾ ${esc(c)} <span>${par[c].length}</span></td></tr>${par[c].slice(0, 4).map(ligne).join('')}${par[c].length > 4 ? `<tr><td colspan="6" class="ma-plus">${par[c].length - 4} de plus</td></tr>` : ''}`).join('')
      + cats.slice(3, 10).map(c => `<tr class="ma-gr ferme"><td colspan="6">▸ ${esc(c)} <span>${par[c].length}</span></td></tr>`).join('');
    const zero = L.filter(l => l.stock <= 0).length;
    cadre('stock', 'stock', resume(`<b>${S.references} références</b> · <span class="ma-ko">${S.alertes} sous le minimum</span> · ${zero} à zéro · dernier inventaire le ${fDA(S.dernierComptage)} à ${String(S.dernierComptage || '').slice(11, 16)}. Le minimum se règle par jour ; « Nouvelle commande » le multiplie par la période.`)
      + carte(`<table><thead><tr><th>Matière</th><th class="num">En stock</th><th class="num">Minimum / jour</th><th class="num">Minimum 7 jours</th><th>Modifié le</th><th></th></tr></thead><tbody>${corps}</tbody></table>`),
      `<div class="seg ma-seg"><button class="is-on">Sous le minimum ${S.alertes}</button><button>À zéro ${zero}</button><button>Tout ${S.references}</button></div><input class="input ma-q" placeholder="Rechercher">`);
  }
  function inventaire() {
    const L = (D.stock.lignes || []).filter(l => l.categorie === 'Matières premières (laitier)').slice(0, 10);
    const C = [2, 0, 6, null, 3.5, null, 12, 1, null, null];
    const corps = L.map((l, i) => { const k = /^(g|ml)$/i.test(l.unite || '') ? 250 : 1, c = C[i] == null ? null : C[i] * k, sys = (i % 4 === 0 ? 4 : (i % 3 === 0 ? 1 : 0)) * k, e = c == null ? null : c - sys;
      return `<tr><td>${esc(l.ref)}</td><td class="num">${fQ(sys)} <span class="ma-u">${esc(l.unite)}</span></td><td class="num"><span class="ma-saisie${c == null ? ' vide' : ''}">${c == null ? '' : fQ(c)}</span></td><td class="num ${e == null ? 'ma-faible' : e < 0 ? 'ma-ko' : e > 0 ? 'ma-bleu' : 'ma-ok'}">${e == null ? 'pas compté' : e === 0 ? '✓' : (e > 0 ? '+ ' : '− ') + fQ(Math.abs(e))}</td></tr>`; }).join('');
    cadre('stock', 'inventaire', `<div class="ma-barre"><div class="seg"><button class="is-on">Saisir</button><button>Scanner</button></div>${champ('Catégorie', 'Matières premières (laitier) ▾', 'ma-w')}<span class="ma-aide">Catégorie 4 sur 38 · 6 comptées sur 10 · 41 sur ${D.stock.references} en tout</span><span style="flex:1"></span><button class="btn btn--sm">‹ Précédente</button><button class="btn btn--sm">Suivante ›</button></div>`
      + carte(`<table><thead><tr><th>Matière</th><th class="num">Dans le système</th><th class="num">Compté</th><th class="num">Écart</th></tr></thead><tbody>${corps}</tbody></table>`)
      + `<div class="ma-fin"><span class="ma-aide">Une matière pas comptée garde son stock ; un 0 compté le met à zéro. Le résumé montre tous les écarts avant de valider.</span><span style="flex:1"></span><button class="btn btn--ghost">Recommencer la catégorie</button><button class="btn btn--primary">Résumé et validation</button></div>`);
  }
  function historique() {
    const der = D.stock.dernierComptage || '2026-11-30 06:33:31';
    const L = [[der, 'Max D.', 'saisi', 2841.2], ['2026-11-23 06:41:02', 'Max D.', 'saisi', 3105.7], ['2026-11-16 06:28:44', 'Sandra', 'scanné', 2988.4], ['2026-11-09 06:52:10', 'Max D.', 'saisi', 3216.9], ['2026-11-02 07:05:33', 'Max D.', 'saisi', 2760.1]];
    const corps = L.map((r, i) => `<tr><td>${fDA(r[0])}<span class="sub">${r[0].slice(11, 16)}</span></td><td>${esc(r[1])}</td><td>${r[2]}</td><td class="num">${fE(r[3])}</td><td class="ma-act"><button class="linklike">PDF</button>${i === 0 ? '<button class="linklike">modifier</button><button class="btn btn--danger btn--sm">Annuler cet inventaire</button>' : ''}</td></tr>`).join('');
    cadre('stock', 'historique', resume('Chaque inventaire validé, le plus récent en haut. Seul le dernier se modifie ou s’annule : annulé, le stock d’avant revient.')
      + carte(`<table><thead><tr><th>Le</th><th>Par</th><th>Mode</th><th class="num">Valeur estimée HT</th><th></th></tr></thead><tbody>${corps}</tbody></table>`));
  }

  /* --- Réclamations ---------------------------------------------------------------------------------------- */
  /** Produits : la page d'aujourd'hui (Achats › Réclamations), avec ses deux onglets au-dessus. */
  function produits() {
    rail('reclamations');
    const dash = document.getElementById('dash'), nav = dash.querySelector('.db-nav');
    dash.querySelectorAll('.ma-tabs-seuls').forEach(n => n.remove());
    nav.insertAdjacentHTML('afterend', `<nav class="page-tabs ma-tabs ma-tabs-seuls">${ONGLETS.reclamations.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === 'produits' ? ' is-on' : ''}">${l}</button>`).join('')}</nav>`);
  }
  function hors() {
    const four = D.refs.fournisseurs.map(f => f.nom.trim());
    const cmd = (D.refs.livraisons || []).filter(l => l.fournisseur === '1').slice(0, 3);
    const MOTIFS = ['Livraison en retard', 'Chauffeur ou transport', 'Facture ou avoir', 'Palette ou emballage de transport', 'Commande incomplète', 'Autre'];
    cadre('reclamations', 'hors', `<div class="ma-2col"><section class="card ma-form"><h3 class="ma-h3">Signaler un problème hors produit</h3>
        <div class="ma-f"><span class="field-label">Fournisseur</span><div class="input ma-faux">${esc(four[0])} ▾</div></div>
        <div class="ma-f"><span class="field-label">Commande concernée <em>facultatif</em></span><div class="input ma-faux">${esc(cmd[0] ? cmd[0].cle + ' · ' + fD(cmd[0].le) : 'Aucune')} ▾</div></div>
        <div class="ma-f"><span class="field-label">Le problème</span><div class="ma-motifs">${MOTIFS.map((m, i) => `<button class="btn btn--sm${i === 0 ? ' ma-on' : ''}">${m}</button>`).join('')}</div></div>
        <div class="ma-f"><span class="field-label">Ce qui s’est passé</span><div class="input ma-faux ma-txt">Livrée à 11 h 20 au lieu de 7 h : la vitrine du matin était vide.</div></div>
        <div class="ma-f"><span class="field-label">Photos <em>facultatif, deux au plus</em></span><div class="ma-photos"><span>＋ photo</span><span>＋ photo</span></div></div>
        <div class="ma-fin"><span style="flex:1"></span><button class="btn btn--primary">Envoyer la réclamation</button></div></section>
      <section class="ma-liste"><div class="ma-lab">Hors produit · 12 derniers mois</div>${D.hors.length ? D.hors.map(h => `<article class="ma-rc"><div class="ma-rc-t"><span>${esc(h.fournisseur)}${h.commande ? ' · ' + esc(h.commande) : ''}</span><span class="ma-faible">${fDA(h.le)} · n° ${esc(h.id)}</span></div>
          <div class="ma-rc-m">Livraison : déchargement · <span class="${h.statut === 'ACCEPTED' ? 'ma-ok' : h.statut === 'REJECTED' ? 'ma-ko' : 'ma-att'}">${h.statut === 'ACCEPTED' ? 'acceptée' : h.statut === 'REJECTED' ? 'refusée' : 'sans suite'}</span></div>
          <p class="ma-rc-x">${esc(String(h.texte || '').replace(/\s+/g, ' ').slice(0, 230))}${String(h.texte || '').length > 230 ? '…' : ''}</p>
          ${h.reponse ? `<p class="ma-rc-r">${esc(h.fournisseur)} · ${fD(h.reponseLe)} : ${esc(h.reponse)}</p>` : ''}</article>`).join('') : '<p class="ma-res">Aucune réclamation hors produit.</p>'}
        <p class="ma-pied">Elles sont aujourd’hui mêlées aux réclamations de produits (le motif « delivery_issue ») : elles passent ici.</p></section></div>`);
  }

  window.MA = { donnees, matieres, tarifs, fournisseurs, enCours, nouvelle, reception, recues, demandes, stock, inventaire, historique, produits, hors };
})();
