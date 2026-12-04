/* Le dashboard au téléphone : ce que la PWA de TF Buddy ouvre (maquette statique, 04/12/2026).
 * apres-A.html (variante A, prudente) et apres-B.html (variante B, comme la PWA) chargent ce fichier ; l'écran se choisit
 * par l'ancre (#0-menu, #1-produits-tarifs…). Le cadre (en-tête, onglets du bas) reprend le balisage du vrai dashboard
 * (dashboard.js : mbEntete, mbOnglets) et sa feuille (dashboard.css) ; le reste : telephone.css.
 * TOUTES LES DONNÉES SONT FICTIVES (magasin « Gosselies », produits, montants, sociétés, campagnes). */
(function () {
  const V = document.documentElement.dataset.variante;
  const ICO = {
    ops: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    exp: '<path d="M5 20V11M11 20V5M17 20v-8M2 20h20"/>',
    ctrl: '<path d="M3 8h4l2-3h6l2 3h4v11H3z"/><circle cx="12" cy="13" r="3.6"/>',
    tach: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="m3 6 1.5 1.5L7 5M3 12l1.5 1.5L7 11M3 18l1.5 1.5L7 17"/>',
    sem: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    prim: '<circle cx="12" cy="9" r="6"/><path d="M8.6 13.8 7 22l5-3 5 3-1.6-8.2"/>',
    // Les entrées du feuillet « Plus » : les tracés du rail (dashboard.js, RAIL_ICO).
    commandes: '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2 2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2M9 12h6M9 16h4"/>',
    camion: '<path d="M10 17h4V5H2v12h3M20 17h2v-3.34a4 4 0 0 0-1.17-2.83L19 9h-5v8h1M7.5 17.5a2.5 2.5 0 1 0 0 .01M17.5 17.5a2.5 2.5 0 1 0 0 .01"/>',
    immeuble: '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M2 21h20M8 7h4M8 11h4M8 15h4"/>',
    produits: '<path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/>',
    boutique: '<path d="M4 7h16l-1.2 13H5.2zM8.5 7V5.5a3.5 3.5 0 0 1 7 0V7M9 11v1M15 11v1"/>',
    pub: '<path d="M4 4h16v12H4zM2 20h20M9 8l4 2-4 2z"/>',
    fonds: '<path d="M3 7h18v12H3zM3 7l3-4h12l3 4M16 13h.5"/>',
    abo: '<path d="M7 3h7l4 4v14H7zM14 3v4h4M10 12h5M10 16h5M10 8h2"/>',
    appareil: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3"/>',
    etiquette: '<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8zM7.5 7.5h.01"/>',
    savoir: '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5v15zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
    assistance: '<path d="M4 13a8 8 0 0 1 16 0M4 13v3a2 2 0 0 0 2 2h1v-6H6a2 2 0 0 0-2 2M20 13v3a2 2 0 0 1-2 2h-1v-6h1a2 2 0 0 1 2 2M17 18c0 1.7-2 3-5 3"/>',
    plus: '<path d="M4 7h16M4 12h16M4 17h16"/>',
  };
  const svg = (k, cls) => `<svg viewBox="0 0 24 24" aria-hidden="true"${cls ? ` class="${cls}"` : ''}>${ICO[k]}</svg>`;

  /* --- le cadre : l'en-tête du téléphone (mbEntete) avec le bouton « Plus », les six onglets du bas (mbOnglets) --- */
  const entete = (sous, plusOn) => `<div class="mb-hd"><div class="l1"><div class="t">Gosselies</div>`
    + `<button type="button" class="mb-ic mb-ic-fc" aria-label="Mon dossier de formation"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICO.savoir}</svg></button>`
    + `<button type="button" class="mb-ic tp-plus${plusOn ? ' on' : ''}" aria-label="Plus">${svg('plus')}</button>`
    + `<button type="button" class="mb-ic" aria-label="relire">↻</button></div>`
    + (sous ? `<div class="sous">${sous}</div>` : '') + '</div>';
  const onglets = on => `<div class="mb-tabs ma-tabs">${[['ops', 'Opérationnel'], ['exp', 'Exploitation'], ['ctrl', 'Contrôle'], ['tach', 'Tâches'], ['sem', 'Semaine'], ['prim', 'Primes']]
    .map(([k, l]) => `<button type="button" class="${on === k ? 'on' : ''}"><i>${svg(k)}</i>${l}</button>`).join('')}</div>`;
  const page = (sous, corps, o) => `<div id="dash" class="mob">${entete(sous, o && o.plusOn)}<div class="mb-sc">${corps}</div>${onglets(o && o.on)}</div>${(o && o.dessus) || ''}`;
  const tabs = (l, on, wrap) => `<div class="tp-tabs"${wrap ? ' style="flex-wrap:wrap"' : ''}>${l.map(x => `<span class="${x === on ? 'on' : ''}">${x}</span>`).join('')}</div>`;

  /* --- le feuillet « Plus » : les pages que le téléphone ouvre en plus des six onglets --- */
  const ent = (ico, lib, sous, d, dc) => `<div class="tp-ent">${svg(ico)}<div class="l">${lib}${sous ? `<small>${sous}</small>` : ''}</div>${d ? `<span class="d${dc ? ' ' + dc : ''}">${d}</span>` : ''}<span class="chev">›</span></div>`;
  function feuilletPlus() {
    const A = V === 'A';
    let h = '<div class="tp-voile"></div><div class="tp-feuil" role="dialog" aria-label="Plus"><div class="poi"></div><h2>Plus</h2>';
    h += '<div class="tp-grp">La journée</div>' + ent('commandes', 'Commandes', 'webshop, comptoir, bureau', '12 aujourd’hui') + ent('camion', 'Tournées', 'le jour de livraison, l’itinéraire') + ent('immeuble', 'Bureaux', 'dont les demandes hors zone', '2 demandes', 'at');
    h += '<div class="tp-grp">Vendre</div>' + ent('produits', 'Produits', A ? 'Tarifs, En caisse · lecture' : 'Tarifs, En caisse, Stock');
    h += '<div class="tp-grp">Marketing</div>' + ent('boutique', 'Boutique en ligne', A ? 'réglages et paiements · lecture' : 'Réglages, Paiements') + (A ? '' : ent('pub', 'Campagnes', 'lues et écrites dans TF Buddy'));
    h += '<div class="tp-grp">Argent</div>' + ent('fonds', 'Redevances', 'les factures, payer par carte', 'en retard', 'ko') + (A ? '' : ent('abo', 'Abonnement TF Buddy', 'la licence, les factures', 'à régler', 'ko'));
    if (!A) { h += '<div class="tp-grp">Le magasin</div>' + ent('appareil', 'Appareils', 'la caisse qui imprime les commandes') + ent('etiquette', 'Imprimante d’étiquettes'); }
    h += '<div class="tp-grp">Aide</div>' + ent('savoir', 'Base de connaissance') + ent('assistance', 'Demande au bureau');
    h += `<p class="tp-pied">${A ? 'Le reste — changer un prix, régler la boutique, les appareils, l’abonnement — se fait à l’ordinateur.' : 'Tout ce que la PWA de TF Buddy ouvre au téléphone, écritures comprises. Chaque écriture part avec le compte TF Buddy du magasin.'}</p></div>`;
    return h;
  }
  /* Derrière le feuillet : le haut d'Opérationnel (chiffres fictifs). */
  const opsFond = `<div class="tp-carte"><div class="corps" style="padding-top:12px"><div class="tp-lab" style="margin-top:0">Objectif du jour</div><div style="font:700 24px/1.15 Gotham,system-ui;letter-spacing:-.02em">1 184 €<span style="font:400 13px Gotham;color:var(--muted)"> sur 1 600 €</span></div><div class="tp-note" style="margin:6px 0 0">projection de fin de journée : 1 655 €</div></div></div>`
    + `<div class="tp-carte"><h3>La vitrine</h3><div class="s">3 références sous le minimum</div></div><div class="tp-carte"><h3>La journée</h3><div class="s">5 personnes au planning · 2 cuissons à venir</div></div>`;
  const pasDate = '<div class="d ma-d" style="margin:8px 0 0"><button type="button" class="ma-pas">‹</button><b>aujourd’hui · vendredi 4 décembre</b><button type="button" class="ma-pas" disabled>›</button></div>';

  /* --- Produits --- */
  const PRODUITS = [
    ['Salé', '2,15', [
      ['Quiche lorraine', '4,90 €', '1,95 €', '2,51', ''],
      ['Croque-monsieur', '4,50 €', '2,25 €', '2,00', 'ko'],
      ['Wrap poulet curry', '6,20 €', '2,48 €', '2,50', 'max'],
      ['Lunch du jour', 'sans prix', 'à compléter', '—', 'sans'],
    ]],
    ['Sucré', '2,40', [
      ['Éclair café', '3,20 €', '1,10 €', '2,91', ''],
      ['Tarte aux pommes, la part', '3,60 €', '1,62 €', '2,22', 'ko'],
      ['Cookie chocolat', '1,90 €', '0,95 €', '2,00', 'ko'],
    ]],
    ['Boissons', '2,15', [
      ['Jus d’orange 33 cl', '2,80 €', '0,98 €', '2,86', ''],
      ['Eau plate 50 cl', '1,60 €', 'à compléter', '—', 'cout'],
    ]],
  ];
  function tarifs(edit) {
    let h = tabs(edit ? ['Tarifs', 'En caisse', 'Stock'] : ['Tarifs', 'En caisse'], 'Tarifs');
    h += '<p class="tp-res"><span class="v">38 produits</span> en vente le 04/12 · <span class="ko">1 au-dessus du maximum</span> · <span class="ko">3 sous le coefficient de leur catégorie</span> · <span class="at">2 au coût à compléter</span></p>';
    h += '<div class="tp-outils"><div class="rech">Produit ou catégorie</div></div>';
    h += '<div class="tp-carte"><table class="tp-t"><thead><tr><th>Produit</th><th class="n">Prix TTC</th><th class="n">Coef.</th></tr></thead><tbody>';
    for (const [cat, coef, l] of PRODUITS) {
      h += `<tr class="grp"><td colspan="3">${cat} · coefficient ${coef}</td></tr>`;
      for (const [nom, prix, cout, k, e] of l) {
        const pc = e === 'max' || e === 'sans' ? 'ko' : '';
        const px = edit ? `<span class="ed${pc ? ' ' + pc : ''}">${prix}</span>` : `<span class="${pc}">${prix}</span>`;
        h += `<tr><td>${nom}<small>${e === 'max' ? 'maximum du réseau 5,90 €' : 'coût ' + (e === 'cout' || e === 'sans' ? '<span class="at">à compléter</span>' : cout)}</small></td><td class="n">${px}</td><td class="n${e === 'ko' ? ' ko' : (k === '—' ? ' mu' : '')}">${k}</td></tr>`;
      }
    }
    h += '</tbody></table></div>';
    h += edit ? '<p class="tp-note">Toucher un prix <span class="ed">souligné</span> le change dans TF Buddy, pour toutes les périodes, après un aperçu (arrondi aux 5 centimes, refusé au-dessus du maximum du réseau).</p>'
      : '<p class="tp-note">Lecture seule au téléphone. Le prix se change à l’ordinateur (Vendre › Produits › Tarifs) ; le coût élément par élément aussi.</p>';
    return h;
  }
  function enCaisse() {
    let h = tabs(['Tarifs', 'En caisse'], 'En caisse');
    h += '<p class="tp-res"><span class="v">29 vendables</span> sur 38 le 04/12 · <span class="ko">9 pas en caisse</span> : pas de prix (3), pas de période en cours (4), plus de stock (2).</p>';
    h += '<div class="tp-outils"><div class="seg"><button class="is-on">Pas en caisse 9</button><button>Vendables 29</button><button>Tous 38</button></div></div>';
    h += '<div class="tp-carte"><table class="tp-t"><thead><tr><th>Produit</th><th>Ce qui manque</th></tr></thead><tbody>'
      + [['Lunch du jour', 'Salé', 'pas de prix'], ['Soupe de saison', 'Salé', 'pas de période en cours'], ['Bûche praliné, la part', 'Sucré', 'pas de période en cours'],
        ['Galette frangipane', 'Sucré', 'pas de période en cours · pas de prix'], ['Cookie chocolat', 'Sucré', 'plus de stock'], ['Eau pétillante 50 cl', 'Boissons', 'plus de stock'],
        ['Thé glacé 33 cl', 'Boissons', 'pas de prix'], ['Smoothie fraise', 'Boissons', 'pas de période en cours']]
        .map(([n, c, m]) => `<tr><td>${n}<small>${c}</small></td><td>${m}</td></tr>`).join('')
      + '</tbody></table></div><p class="tp-note">Lecture seule. TF Buddy refait ce contrôle à chaque vente ; le prix, la période ou le stock se règlent à l’ordinateur.</p>';
    return h;
  }
  function feuilletPrix() {
    return '<div class="tp-voile"></div><div class="tp-feuil" role="dialog" aria-label="Prix de vente"><div class="poi"></div><h2>Wrap poulet curry</h2>'
      + '<div class="corps"><div class="tp-note" style="margin:0">Salé · le prix vaut pour toutes les périodes</div>'
      + '<label class="tp-lab">Prix de vente TTC</label><div class="tp-in foc">5,85<span class="u">€</span></div>'
      + '<div class="apercu">Enregistré : <span class="v">5,85 €</span> (arrondi aux 5 centimes).<br>Maximum du réseau 5,90 € : <span class="ok">accepté</span>.<br>Coût 2,48 € → coefficient <span class="v">2,36</span> (catégorie 2,15) · marge 3,04 € HTVA.</div>'
      + '<div class="tp-act plein"><button class="btn">Annuler</button><button class="btn btn--primary">Enregistrer dans TF Buddy</button></div>'
      + '<p class="tp-note" style="margin-top:10px">Le compte TF Buddy du magasin signe. Sans réponse : « issue incertaine, relisez » — jamais renvoyé.</p></div></div>';
  }
  function stock() {
    let h = tabs(['Tarifs', 'En caisse', 'Stock'], 'Stock');
    h += '<p class="tp-res">Dernier comptage le 02/12 · <span class="at">4 produits jamais comptés</span> · le nombre compté remplace celui de TF Buddy.</p>';
    h += '<div class="tp-outils"><div class="rech">Produit ou code</div></div>';
    h += '<div class="tp-carte"><table class="tp-t"><thead><tr><th>Produit · lu dans TF Buddy</th><th class="n">Compté</th></tr></thead><tbody>'
      + [['Jus d’orange 33 cl', '14', '12', 'foc'], ['Eau plate 50 cl', '36', '36', ''], ['Chips sel 40 g', '22', '', ''], ['Cookie chocolat', '0', '', ''], ['Thé glacé 33 cl', 'jamais compté', '', '']]
        .map(([n, l, c, f]) => `<tr><td>${n}<small${l === 'jamais compté' ? ' class="at"' : ''}>${l === 'jamais compté' ? l : 'lu : ' + l}</small></td><td class="n"><div class="tp-cpt" style="justify-content:flex-end"><span>−</span><b class="${f}">${c || '&nbsp;'}</b><span>+</span></div></td></tr>`).join('')
      + '</tbody></table></div>'
      + '<div class="tp-act plein"><button class="btn btn--primary">Enregistrer le comptage (2)</button></div>'
      + '<p class="tp-note" style="margin-top:10px">Chaque nombre part avec ce que l’écran a lu : si TF Buddy a bougé entre-temps (une vente), le comptage est refusé et relu.</p>';
    return h;
  }

  /* --- Boutique en ligne --- */
  function boutiqueLecture() {
    return '<p class="tp-res">Lu dans TF Buddy. <span class="v">Lecture seule</span> au téléphone : les réglages et Stripe se changent à l’ordinateur.</p>'
      + '<div class="tp-carte"><h3>Retrait sur place</h3><div class="corps"><dl class="tp-kv"><dt>Proposé</dt><dd class="ok">oui</dd><dt>Jours</dt><dd>mardi → dimanche</dd><dt>Remise</dt><dd>07:30 – 18:30</dd><dt>Délai minimum</dt><dd>2 heures</dd><dt>Créneaux</dt><dd>7 · 60 min · 12 commandes</dd></dl></div></div>'
      + '<div class="tp-carte"><h3>Livraison</h3><div class="corps"><dl class="tp-kv"><dt>Proposée</dt><dd class="mu">non, coupée tous les jours</dd></dl></div></div>'
      + '<div class="tp-carte"><h3>Exceptions à venir</h3><div class="corps"><dl class="tp-kv"><dt>jeu. 24/12</dt><dd>retrait jusqu’à 16:00</dd><dt>ven. 25/12</dt><dd class="ko">fermé</dd><dt>ven. 01/01</dt><dd class="ko">fermé</dd></dl></div></div>'
      + '<div class="tp-carte"><h3>Paiements en ligne</h3><div class="corps"><dl class="tp-kv"><dt>Compte Stripe</dt><dd class="at">configuration en cours</dd><dt>Encaissement</dt><dd class="mu">désactivé</dd><dt>Environnement</dt><dd class="at">test, aucun paiement réel</dd></dl><p class="tp-note" style="margin:10px 0 0">Stripe demande des informations : à compléter à l’ordinateur (Marketing › Boutique en ligne › Paiements).</p></div></div>';
  }
  function boutiqueReglages() {
    return tabs(['Réglages', 'Paiements'], 'Réglages')
      + '<div class="tp-carte"><h3>Retrait sur place</h3><div class="s" style="color:var(--green)">Ouvert mardi → dimanche · 07:30 – 18:30</div><div class="corps">'
      + '<div class="tp-coche"><i class="on">✓</i><div>Proposer le retrait dans la boutique en ligne</div></div>'
      + '<label class="tp-lab">Jours</label><div class="tp-jours">' + ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim'].map((j, i) => `<span class="${i ? 'on' : ''}">${j}</span>`).join('') + '</div>'
      + '<label class="tp-lab">Remise de … à …</label><div class="tp-rang"><div class="tp-in">07:30</div><span class="mu">–</span><div class="tp-in foc">18:00</div></div>'
      + '<div class="tp-rang" style="gap:10px"><div style="flex:1"><label class="tp-lab">Délai minimum<small>heures</small></label><div class="tp-in">2</div></div><div style="flex:1"><label class="tp-lab">Par créneau</label><div class="tp-in">12</div></div></div>'
      + '<label class="tp-lab">Créneaux proposés<small>7</small></label><div class="tp-in" style="color:var(--muted-2);font-size:13px">08:00 – 09:00 · 09:00 – 10:00 · … <span class="u">voir ›</span></div>'
      + '<div class="tp-act"><button class="btn btn--primary">Enregistrer le retrait</button></div></div></div>'
      + '<div class="tp-carte"><h3>Livraison</h3><div class="s">Coupée tous les jours · ouvrir ›</div></div>'
      + '<div class="tp-carte"><h3>Exceptions par date</h3><div class="s">3 à venir · ouvrir ›</div></div>'
      + '<p class="tp-note">Chaque bloc s’enregistre seul, dans TF Buddy, avec le compte du magasin. La boîte e-mail (SMTP) reste à l’ordinateur.</p>';
  }
  function boutiquePaiements() {
    return tabs(['Réglages', 'Paiements'], 'Paiements')
      + '<div class="tp-carte"><h3>Compte Stripe du magasin</h3><div class="corps"><dl class="tp-kv"><dt>Vendeur</dt><dd>SRL Boulangerie Exemple</dd><dt>Environnement</dt><dd class="at">test, aucun paiement réel</dd><dt>Statut</dt><dd class="at">configuration en cours</dd><dt>Encaissement</dt><dd class="mu">désactivé</dd><dt>Virements</dt><dd class="mu">désactivés</dd></dl>'
      + '<p class="tp-note" style="margin:10px 0 0;color:var(--prize-ink)">Stripe demande des informations supplémentaires.</p>'
      + '<div class="tp-coche"><i></i><div>Je confirme représenter le vendeur indiqué et connecter son compte pour recevoir les paiements de ce magasin.</div></div>'
      + '<div class="tp-act plein"><button class="btn btn--primary" disabled>Poursuivre la configuration</button></div>'
      + '<p class="tp-note" style="margin:10px 0 0">Stripe s’ouvre dans un nouvel onglet et ramène au dashboard (« Actualiser le statut »).</p></div></div>';
  }

  /* --- Redevances (les deux variantes) --- */
  function redevances() {
    return '<p class="tp-res"><span class="ko">2 007,57 € en retard depuis le 16 nov.</span> (1 facture) · 2 091,57 € à payer avant le 15 déc. · Redevances 2026 : 9 560,28 € TTC sur 5 factures.</p>'
      + '<div class="tp-act plein" style="margin:0 0 12px"><button class="btn btn--primary">Payer 2 007,57 € par carte</button></div>'
      + '<div class="tp-carte"><table class="tp-t"><thead><tr><th>Période</th><th class="n">TTC</th><th>Statut</th></tr></thead><tbody>'
      + [['Novembre 2026', 'RB-202611-0003', '2 091,57 €', 'émise', 'at', 'échéance 15 déc.'], ['Octobre 2026', 'RB-202610-0003', '2 007,57 €', 'en retard', 'ko', 'depuis 18 jours'],
        ['Septembre 2026', 'RB-202609-0003', '1 917,18 €', 'payée', 'ok', ''], ['Août 2026', 'RB-202608-0003', '1 741,34 €', 'payée', 'ok', ''], ['Juillet 2026', 'RB-202607-0003', '1 802,62 €', 'payée', 'ok', '']]
        .map(([p, r, m, s, c, x]) => `<tr><td><span class="lien">${p}</span><small>${r}</small></td><td class="n">${m}</td><td class="${c}">${s}${x ? `<small>${x}</small>` : ''}</td></tr>`).join('')
      + '</tbody></table></div><p class="tp-note">Une période ouvre sa fiche et le PDF de TF Buddy. « Payer par carte » ouvre Stripe dans un nouvel onglet ; au retour, « Vérifier le paiement ».</p>';
  }
  /* --- Base de connaissance (les deux variantes : déjà au téléphone, par Demande au bureau ; ici depuis « Plus ») --- */
  function savoir() {
    const k = (t, r, d) => `<li style="padding:10px 0;border-bottom:1px solid var(--row-line);list-style:none"><div style="font-size:13.5px"><span class="lien" style="text-decoration:underline;text-decoration-color:var(--line);text-underline-offset:3px">${t}</span>${d ? ` <span style="color:var(--faint);font-size:12px">· ${d}</span>` : ''}</div><div style="font-size:12px;color:var(--muted);margin-top:3px;line-height:1.4">${r}</div></li>`;
    return tabs(['Mes demandes', 'Demandes au réseau', 'Consultants', 'Réunions', 'Base de connaissance'], 'Base de connaissance', true)
      + '<div class="tp-outils"><div class="rech">Titre ou résumé</div></div>'
      + '<div class="tp-carte"><h3>Caisse et application</h3><ul style="margin:0;padding:0 14px 4px">' + k('Clôturer la caisse le soir', 'Les étapes de la clôture et l’envoi du rapport.') + k('Faire une correction de ticket', 'Rendre une partie d’un ticket, avec le motif.', 'jusqu’au 3 janv.') + '</ul></div>'
      + '<div class="tp-carte"><h3>Hygiène et sécurité</h3><ul style="margin:0;padding:0 14px 4px">' + k('Le plan de nettoyage de la semaine', 'Qui nettoie quoi, chaque jour, et la fiche à signer.') + k('Températures des frigos', 'Les relevés du matin et du soir.') + '</ul></div>';
  }

  /* --- Campagnes (B) --- */
  function campagnes() {
    return '<p class="tp-res">Lues dans TF Buddy · <span class="ok">1 en cours</span> · <span class="at">1 en préparation</span>. Une campagne du réseau se lit, elle ne s’écrit pas.</p>'
      + '<div class="tp-act plein" style="margin:0 0 12px"><button class="btn btn--primary">Nouvelle campagne</button></div>'
      + '<div class="tp-carte"><table class="tp-t"><thead><tr><th>Campagne</th><th>État</th></tr></thead><tbody>'
      + [['Lunch d’hiver', 'du 16/11 au 20/12 · du magasin', 'en cours', 'ok'], ['Galette des rois', 'du 04/01 au 17/01 · du magasin', 'en préparation', 'at'],
        ['Les fêtes au comptoir', 'du 14/12 au 31/12 · du réseau', 'lecture seule', 'mu'], ['Rentrée des bureaux', 'du 01/09 au 30/09 · du magasin', 'terminée', 'mu']]
        .map(([n, s, e, c]) => `<tr><td><span class="lien">${n}</span><small>${s}</small></td><td class="${c}">${e}</td></tr>`).join('')
      + '</tbody></table></div><p class="tp-note">« Nouvelle campagne » : l’assistant à étapes de TF Buddy (analyse, objectifs, photo, aperçu), une étape par écran ; la photo se prend au téléphone.</p>';
  }
  /* --- Réglages TF Buddy (B) --- */
  const rgTabs = on => tabs(['Appareils', 'Étiquettes', 'Abonnement'], on);
  function appareils() {
    return rgTabs('Appareils')
      + '<div class="tp-carte"><h3>Impression automatique des commandes</h3><div class="s">Chaque nouvelle commande en ligne s’imprime sur la caisse choisie.</div><div class="corps"><label class="tp-lab" style="margin-top:0">Caisse d’impression</label><div class="tp-in">Caisse comptoir<span class="u">▾</span></div><div class="tp-act"><button class="btn btn--primary" disabled>Enregistrer</button></div></div></div>'
      + '<div class="tp-carte"><h3>Les appareils du magasin</h3><div class="s">Un appareil s’ajoute depuis la caisse elle-même.</div><table class="tp-t"><thead><tr><th>Appareil</th><th>Imprime</th></tr></thead><tbody>'
      + '<tr><td>Caisse comptoir<small>caisse</small></td><td>les commandes en ligne</td></tr><tr><td>Caisse terrasse<small>caisse</small></td><td class="mu">—</td></tr><tr><td>Tablette cuisine<small>tablette de cuisine</small></td><td class="mu">—</td></tr></tbody></table></div>';
  }
  function etiquettes() {
    return rgTabs('Étiquettes')
      + '<div class="tp-carte"><h3>Imprimante des étiquettes produits</h3><div class="s">TF Buddy met les étiquettes en file ; la caisse choisie les imprime. Rien ne s’imprime depuis le téléphone.</div><div class="corps">'
      + '<p class="tp-note" style="margin:0 0 4px;color:var(--prize-ink)">Aucun appareil choisi : l’impression des étiquettes est en pause.</p>'
      + '<label class="tp-lab">Appareil d’impression</label><div class="tp-in foc">Caisse comptoir<span class="u">▾</span></div>'
      + '<div class="tp-coche"><i class="on">✓</i><div>Imprimer à la réception des produits de la cuisine<small>Une étiquette par pièce reçue ; 1 000 au plus par réception.</small></div></div>'
      + '<div class="tp-act"><button class="btn btn--primary">Enregistrer</button></div></div></div>';
  }
  function abonnement() {
    return rgTabs('Abonnement')
      + '<div class="tp-carte"><h3>TF Buddy — abonnement mensuel</h3><div class="s"><span style="color:var(--stop)">Paiement en retard</span> · valable jusqu’au 30 nov. · délai de grâce jusqu’au 14 déc.</div><div class="corps">'
      + '<div class="tp-act plein" style="margin-top:0"><button class="btn btn--primary">Régler le paiement</button></div>'
      + '<p class="tp-note" style="margin:10px 0 0">Le portail de Stripe s’ouvre dans un nouvel onglet : la carte, les factures, la résiliation. Le dashboard ne voit jamais la carte ; au retour, « Vérifier ».</p></div></div>'
      + '<div class="tp-carte"><h3>Factures de l’abonnement</h3><table class="tp-t"><thead><tr><th>Date</th><th class="n">Montant</th><th>Statut</th></tr></thead><tbody>'
      + '<tr><td><span class="lien">1 déc. 2026</span><small>AB-0001</small></td><td class="n">149,00 €</td><td class="at">à payer</td></tr><tr><td><span class="lien">1 nov. 2026</span><small>AB-0002</small></td><td class="n">149,00 €</td><td class="ok">payée</td></tr><tr><td><span class="lien">1 oct. 2026</span><small>AB-0003</small></td><td class="n">149,00 €</td><td class="ok">payée</td></tr></tbody></table></div>';
  }

  /* --- les écrans de chaque variante : [titre de la légende, sous-titre de l'en-tête, corps, options] --- */
  const menu = () => ['le menu : « Plus » dans l’en-tête (☰), un feuillet par-dessus Opérationnel', '', pasDate.replace('margin:8px 0 0', 'margin:4px 0 12px') + opsFond, { on: 'ops', plusOn: true, dessus: feuilletPlus() }];
  const ECRANS = {
    A: {
      '0-menu': menu(),
      '1-produits-tarifs': ['Produits › Tarifs, en lecture', 'Produits <span class="ch">· lecture</span>', tarifs(false)],
      '2-produits-en-caisse': ['Produits › En caisse, en lecture', 'Produits <span class="ch">· lecture</span>', enCaisse()],
      '3-boutique': ['Boutique en ligne, en lecture (réglages et paiements sur une page)', 'Boutique en ligne <span class="ch">· lecture</span>', boutiqueLecture()],
      '4-redevances': ['Redevances (lire, PDF, payer par carte)', 'Redevances', redevances()],
      '5-base-connaissance': ['Base de connaissance, ouverte depuis « Plus »', 'Base de connaissance', savoir()],
    },
    B: {
      '0-menu': menu(),
      '1-produits-tarifs': ['Produits › Tarifs : un prix souligné se change', 'Produits', tarifs(true)],
      '2-produits-prix': ['Produits › Tarifs : changer un prix (aperçu, puis TF Buddy)', 'Produits', tarifs(true), { dessus: feuilletPrix() }],
      '3-produits-stock': ['Produits › Stock : compter', 'Produits', stock()],
      '4-campagnes': ['Campagnes de TF Buddy : lire, créer', 'Campagnes', campagnes()],
      '5-boutique-reglages': ['Boutique en ligne › Réglages, modifiables', 'Boutique en ligne', boutiqueReglages()],
      '6-boutique-paiements': ['Boutique en ligne › Paiements (Stripe)', 'Boutique en ligne', boutiquePaiements()],
      '7-redevances': ['Redevances (comme A)', 'Redevances', redevances()],
      '8-reglages-appareils': ['Réglages TF Buddy › Appareils', 'Réglages TF Buddy', appareils()],
      '9-reglages-etiquettes': ['Réglages TF Buddy › Imprimante d’étiquettes', 'Réglages TF Buddy', etiquettes()],
      '10-abonnement': ['Réglages TF Buddy › Abonnement', 'Réglages TF Buddy', abonnement()],
    },
  };
  function rendre() {
    const L = ECRANS[V], cle = (location.hash || '#0-menu').slice(1), e = L[cle] || L['0-menu'];
    document.body.className = 'avec-leg';
    document.body.innerHTML = `<div class="tp-leg">APRÈS ${V} · ${e[0]} · données fictives</div>` + page(e[1], e[2], e[3]);
    // Les montants ne se coupent pas : espace insécable dans « 2 007,57 € » (texte seulement, jamais les tracés SVG).
    const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let n = w.nextNode(); n; n = w.nextNode()) { n.nodeValue = n.nodeValue.replace(/(\d) (?=\d{3}\b)/g, '$1 ').replace(/(\d) (€|%)/g, '$1 $2'); }
    // La légende peut prendre deux lignes : l'écran commence dessous.
    const hl = document.querySelector('.tp-leg').offsetHeight, d = document.getElementById('dash'), hd = d.querySelector('.mb-hd');
    d.style.paddingTop = hl + 'px'; hd.style.top = hl + 'px';
  }
  window.addEventListener('hashchange', rendre);
  rendre();
})();
