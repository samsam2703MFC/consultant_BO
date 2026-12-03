/* Maquette « Le rail et ses onglets pour reprendre TF Buddy » (03/12/2026). Posée sur le vrai dashboard par capturer.cjs.
 * Le plan : chaque écran du panel TF Buddy (ThaiZu/tfb-panel, views/page_components/navigation_items.twig) trouve sa place
 * dans le rail du dashboard magasin, en entrée ou en onglet. Rien n'est codé : c'est l'étape 1, à valider.
 *   window.MR.rail('A' | 'B')  — le rail proposé (A : à plat ; B : groupes repliables)
 *   window.MR.plan()           — le plan, entrée par entrée : ses onglets, ce qui vient de TF Buddy
 *   window.MR.barre()          — Recherche et Notifications dans la barre du haut
 * Ce qui est nouveau (une entrée, un onglet, un bouton de la barre) est écrit en bordeaux, sans pastille. */
window.MR = (() => {
  const ICO = {
    four: 'M3 4h18v16H3zM3 9h18M7 13h10v4H7zM7 6.5h.01M10 6.5h.01',
    rapport: 'M6 2h9l5 5v15H6zM14 2v6h6M9 18v-3M12 18v-6M15 18v-4',
    caisse: 'M4 10h16v10H4zM7 10V4h10v6M8 14h2M12 14h2M8 17h8',
    facture: 'M6 2h12v20l-3-2-3 2-3-2-3 2zM9 7h6M9 11h6M9 15h3',
    matiere: 'M4 7l8-4 8 4v10l-8 4-8-4zM4 7l8 4 8-4M12 11v10',
    cmdfour: 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2 2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2M9 14l2 2 4-4',
    stock: 'M3 3h18v4H3zM5 7v14h14V7M10 11h4',
    reclam: 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
    boutique: 'M3 9l1.5-5h15L21 9M3 9v11h18V9M3 9h18M9 20v-6h6v6',
    aide: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.9 4.9l4.3 4.3M14.8 14.8l4.3 4.3M14.8 9.2l4.3-4.3M4.9 19.1l4.3-4.3',
    loupe: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5.2-5.2',
    cloche: 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
  };
  const svg = d => `<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"></path></svg>`;
  // L'icône d'une entrée qui existe déjà : celle du vrai rail.
  const icone = (v, i) => { const s = document.querySelector(`#db-rail [data-vue="${v}"] svg`); return ICO[i] ? svg(ICO[i]) : s ? s.outerHTML : svg(ICO.rapport); };

  /* Le plan. n : entrée nouvelle ; o : les onglets ([libellé, 1] = onglet nouveau) ; plus : ce qui s'ajoute sans être un
   * onglet ; tf : les écrans du panel TF Buddy qu'elle reprend ; deja : ce qu'elle couvre déjà. */
  const G = [
    ['La journée', [
      { v: 'ops', l: 'Opérationnel', deja: 'Résumé du jour' },
      { v: 'commandes', l: 'Commandes', o: ['Liste', 'Tournées', ['Préparation', 1]], plus: 'Nouvelle commande · modifier · supprimer', tf: 'Commandes clients : créer, modifier, statut de préparation, fiches de production et de préparation (PDF)' },
      { v: 'production', l: 'Production', i: 'four', n: 1, o: ['Plan du jour', 'Suivi et recuissons', ['Modèle de la semaine', 1], ['Retours', 1], 'Paramètres'], tf: 'Production ; modèle hebdomadaire, retours physiques, réconciliation (la page /production du cockpit entre dans le rail)' },
      { v: 'taches', l: 'Tâches', plus: 'le rappel des tâches en retard', tf: 'le rappel des tâches en retard, à l’ouverture' },
      { v: 'actions', l: 'Plan d’action' },
      { v: 'morts', l: 'Temps morts' },
      { v: 'equipe', l: 'Mon équipe', o: ['Responsabilités', 'Planning', 'Primes', 'Options'], plus: 'Nouvelle personne · activer, désactiver', tf: 'Employés : créer, activer, désactiver', deja: 'Carte des responsabilités, Horaires' },
    ]],
    ['Livraison', [
      { v: 'tournees', l: 'Tournées', deja: 'Tournées de livraison (fait le 03/12)' },
      { v: 'sites', l: 'Sites de livraison' },
      { v: 'bureaux', l: 'Bureaux', deja: 'Bureaux, demandes de zone de livraison' },
      { v: 'membres', l: 'Clients des bureaux' },
    ]],
    ['Les chiffres', [
      { v: 'semaine', l: 'Semaine', deja: 'Performance des ventes' },
      { v: 'mois', l: 'Mois' },
      { v: 'annee', l: 'Année' },
      { v: 'rapports', l: 'Rapports', i: 'rapport', n: 1, o: [['Journalier', 1], ['Mensuel', 1], ['Période', 1], ['Ventes et marge', 1], ['Objectifs', 1]], tf: 'Rapports de vente (CSV, cash-flow, rapport Z en PDF) ; Objectifs de vente' },
      { v: 'caisse', l: 'Caisse', i: 'caisse', n: 1, o: [['Tickets', 1], ['Corrections', 1], ['Contrôle', 1]], tf: 'Transactions ; Corrections des ventes ; Contrôle des ventes' },
      { v: 'factures', l: 'Factures', i: 'facture', n: 1, o: [['À facturer', 1], ['Émises', 1], ['Paiements différés', 1], ['Documents', 1], ['Peppol', 1]], tf: 'Factures : à facturer, émises, avoirs, transactions et documents, statut Peppol ; Paiements différés' },
      { v: 'tresorerie', l: 'Trésorerie', o: ['Plan', 'Fournisseurs', 'Paiements', 'Budget & étude', 'Frais', ['Redevances', 1], 'Mode d’emploi'], tf: 'Redevances de franchise', deja: 'Frais du magasin' },
    ]],
    ['Vendre', [
      { v: 'analyse', l: 'Analyse', deja: 'Comparaison des magasins' },
      { v: 'produits', l: 'Produits', o: ['Développement', ['Tarifs', 1], ['En caisse', 1], ['Périodes', 1], ['Stock', 1], ['Pertes', 1]], tf: 'Tarifs ; Vue des ventes (pourquoi un produit ne se vend pas en caisse) ; Périodes de disponibilité ; Stock des produits ; Pertes', deja: 'Produits' },
      { v: 'promos', l: 'Promotions' },
      { v: 'clients', l: 'Clients', o: ['Particuliers', 'Entreprises B2B', 'Analyse B2B'], deja: 'Clients particuliers, Entreprises B2B, Analyse B2B' },
      { v: 'offres', l: 'Offres', deja: 'Offres' },
      { v: 'concurrence', l: 'Concurrence', deja: 'Concurrence, Comparaison des prix' },
    ]],
    ['Achats', [
      { v: 'matieres', l: 'Matières', i: 'matiere', n: 1, o: [['Matières', 1], ['Tarifs', 1], ['Fournisseurs', 1]], tf: 'Matières premières ; Tarifs des matières premières ; fournisseurs, contacts, emballages' },
      { v: 'cmdfour', l: 'Commandes fournisseurs', i: 'cmdfour', n: 1, o: [['En cours', 1], ['Nouvelle', 1], ['Reçues', 1], ['Demandes d’achat', 1]], tf: 'Commandes de matières premières ; demandes d’achat' },
      { v: 'stock', l: 'Stock et inventaires', i: 'stock', n: 1, o: [['Stock', 1], ['Inventaire', 1], ['Historique', 1]], tf: 'Stock des matières premières ; Inventaires (manuel, scanner, historique)' },
      { v: 'reclamation', l: 'Réclamations', i: 'reclam', n: 1, o: ['Produits', ['Hors produit', 1]], tf: 'Réclamations sur les matières premières (le bouton « ✎ Réclamation » de l’Opérationnel devient une entrée)' },
    ]],
    ['Marketing', [
      { v: 'marketing', l: 'Mon marketing', o: ['Mon marketing', ['Campagnes locales', 1]], tf: 'Campagnes (celles que le magasin crée)' },
      { v: 'social', l: 'Réseaux sociaux' },
      { v: 'fidelite', l: 'Fidélité', o: ['Profils des clients', 'Cartes de fidélité'] },
      { v: 'catalogue', l: 'Mon catalogue', o: ['Mon catalogue', ['Supports marketing', 1]], tf: 'Supports marketing' },
      { v: 'bon', l: 'Bon de commande' },
      { v: 'boutique', l: 'Boutique en ligne', i: 'boutique', n: 1, o: [['Réglages', 1], ['Paiements', 1]], tf: 'Paramètres de la boutique en ligne ; Paiements en ligne' },
    ]],
    ['Se former et aide', [
      { v: 'formation', l: 'Formations et suivi', deja: 'Base de connaissances' },
      { v: 'assistance', l: 'Assistance', i: 'aide', n: 1, o: [['Mes demandes', 1], ['Demandes au réseau', 1], ['Consultants', 1], ['Réunions', 1]], tf: 'Demandes d’assistance, Nouvelle demande ; Consultants ; Réunions ; Demandes (post, nouveau produit, développement)', deja: '« Demande au bureau » de l’assistant' },
    ]],
  ];
  // Hors du rail : la roue des Paramètres et la barre du haut.
  const AUTRES = [
    ['Paramètres (la roue)', [
      ['Magasin', [['Appareils', 1], ['Imprimante d’étiquettes', 1], ['Paramètres de vente', 1]], 'Appareils ; Imprimante d’étiquettes ; Paramètres de vente (jours des menus, prix des produits composés)'],
      ['Messages de TF Buddy', [['Facture', 1], ['Offre', 1], ['Commande de matières', 1], ['Relances de paiement', 1]], 'Modèles de messages'],
      ['Compte', [['Mon profil', 1], ['Abonnement', 1]], 'Mon profil (code PIN) ; Abonnement'],
    ]],
    ['Barre du haut', [
      ['Recherche', [['Rechercher', 1]], 'la recherche globale'],
      ['Notifications', [['Historique', 1]], 'Notifications'],
    ]],
  ];

  const ong = o => (o || []).map(x => Array.isArray(x) ? `<span class="mr-neuf">${x[0]}</span>` : `<span>${x}</span>`).join('<i>·</i>');

  function rail(mode, actif) {
    const R = document.getElementById('db-rail'), box = R.querySelector('.sidebar__groups');
    if (!R.dataset.mrIco) { R.dataset.mrIco = '1'; }
    // Les icônes du vrai rail, lues une fois (le rail se redessine ensuite).
    if (!window.MR._ico) { window.MR._ico = {}; R.querySelectorAll('[data-vue]').forEach(b => { const s = b.querySelector('svg'); if (s) { window.MR._ico[b.dataset.vue] = s.outerHTML; } }); }
    const ic = e => ICO[e.i] ? svg(ICO[e.i]) : (window.MR._ico[e.v] || svg(ICO.rapport));
    box.querySelectorAll('.sidebar__group').forEach(g => { if (g.querySelector('.sidebar__group-label') || g.classList.contains('mr-g')) { g.remove(); } });
    const ouverts = mode === 'B' ? new Set(['La journée', 'Achats']) : null;
    const html = G.map(([g, L]) => {
      const nNeuf = L.filter(e => e.n).length;
      if (ouverts && !ouverts.has(g)) {
        return `<div class="sidebar__group mr-g mr-ferme"><button type="button" class="mr-gl"><span>${g}</span><span class="mr-nb">${L.length}</span><span class="mr-chev">›</span></button></div>`;
      }
      const tete = ouverts ? `<button type="button" class="mr-gl mr-ouvert"><span>${g}</span><span class="mr-chev">⌄</span></button>` : `<div class="sidebar__group-label">${g}</div>`;
      return `<div class="sidebar__group mr-g">${tete}${L.map(e => `<button type="button" class="sidebar__item${e.v === actif ? ' is-active' : ''}">${ic(e)}<span class="sidebar__item-label${e.n ? ' mr-neuf' : ''}">${e.l}</span></button>`).join('')}</div>`;
    }).join('');
    box.insertAdjacentHTML('beforeend', html);
    R.scrollTop = 0; box.scrollTop = 0;
  }

  function barre() {
    // Sur la ligne du titre, à droite : les vignettes de la barre restent comme elles sont.
    const nav = document.querySelector('.db-nav'), avs = nav && nav.querySelector('.db-avs');
    if (!nav || nav.querySelector('.mr-barre')) { return; }
    const b = (ic, t) => `<button type="button" class="mr-barre" title="${t}">${svg(ICO[ic])}<span>${t}</span></button>`;
    const box = document.createElement('span'); box.className = 'mr-barres';
    box.innerHTML = b('loupe', 'Rechercher') + b('cloche', 'Notifications');
    nav.insertBefore(box, avs);
  }
  function plan() {
    const d = document.getElementById('dash');
    const kk = (d.querySelector('.kk') || {}).textContent || '';
    const nE = G.reduce((s, [, L]) => s + L.length, 0), nN = G.reduce((s, [, L]) => s + L.filter(e => e.n).length, 0);
    const ligne = e => `<tr><td class="mr-e${e.n ? ' mr-neuf' : ''}">${e.l}</td><td class="mr-o">${ong(e.o) || '<span class="mr-faible">—</span>'}${e.plus ? `<div class="mr-plus">+ <span class="mr-neuf">${e.plus}</span></div>` : ''}</td>
      <td class="mr-tf">${e.tf ? e.tf : ''}${e.deja ? `<div class="mr-deja">déjà là : ${e.deja}</div>` : ''}</td></tr>`;
    const bloc = ([g, L]) => `<tr class="mr-gr"><td colspan="3">${g}</td></tr>${L.map(ligne).join('')}`;
    const autres = AUTRES.map(([g, L]) => `<tr class="mr-gr"><td colspan="3">${g}</td></tr>` + L.map(([n, o, tf]) => `<tr><td class="mr-e">${n}</td><td class="mr-o">${ong(o)}</td><td class="mr-tf">${tf}</td></tr>`).join('')).join('');
    d.innerHTML = `<div class="db-nav db-nav--rail db-nav--seul"><div class="db-vt"><div class="kk">${kk}</div><h1>Le rail et ses onglets</h1></div></div>
      <div class="mr">
        <div class="mr-res">${nE} entrées dans le rail, dont <b>${nN} nouvelles</b> et un groupe nouveau, Achats. En bordeaux : ce qui vient de TF Buddy.</div>
        <section class="card"><table class="ds-table mr-t"><thead><tr><th style="width:190px">Entrée du rail</th><th>Onglets</th><th style="width:36%">Repris du panel TF Buddy</th></tr></thead>
          <tbody>${G.map(bloc).join('')}${autres}</tbody></table></section>
      </div>`;
    window.scrollTo(0, 0);
  }

  return { rail, barre, plan, G, AUTRES };
})();
