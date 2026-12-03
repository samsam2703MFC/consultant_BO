/* Maquette « Livraison dans le rail » (03/12/2026) : la page Tournées de TF Buddy (panel/client-orders/delivery-routes :
 * 1 Tournées · horaires, 2 Sites de livraison, 3 Bureaux, 4 Clients des bureaux) devient un groupe du rail, une entrée
 * par onglet. Données fictives (magasin 3, les bureaux du banc). window.ML.monter('tournees' | 'tournee' | 'sites' |
 * 'bureaux' | 'membres'). Ce que lit et écrit chaque page, dans TF Buddy : LISEZMOI.md. */
window.ML = (() => {
  const ICO = {
    camion: 'M10 17h4V5H2v12h3M20 17h2v-3.34a4 4 0 0 0-1.17-2.83L19 9h-5v8h1M7.5 17.5a2.5 2.5 0 1 0 0 .01M17.5 17.5a2.5 2.5 0 1 0 0 .01',
    epingle: 'M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5',
    immeuble: 'M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M2 21h20M8 7h4M8 11h4M8 15h4',
    personnes: 'M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M22 21v-2a4 4 0 0 0-3-3.9',
    plus: 'M12 5v14M5 12h14', x: 'M18 6L6 18M6 6l12 12', imp: 'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z',
  };
  const svg = d => `<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"></path></svg>`;
  // Le rail : un nombre seulement sur ce qui est à corriger (un site sans tournée, un bureau sans site).
  const ENTREES = [['tournees', 'Tournées', 'camion'], ['sites', 'Sites de livraison', 'epingle', 1], ['bureaux', 'Bureaux', 'immeuble', 1], ['membres', 'Clients des bureaux', 'personnes']];
  let kicker = null;

  const T = [
    { id: 1, nom: 'Midi · Gosselies – Charleroi', c: '#2f6690', qui: 'Camionnette 1 · Kevin', dep: '11:15', j: [1, 2, 3, 4, 5], cr: '12:00 – 13:30', lim: '16:00 la veille', arr: 4, cmd: '23 / 40', on: true },
    { id: 2, nom: 'Matin · Jumet', c: '#3f7d4e', qui: 'Camionnette 2', dep: '08:30', j: [1, 2, 4], cr: '09:00 – 10:00', lim: '16:00 la veille', arr: 1, cmd: '8 / 20', on: true },
    { id: 3, nom: 'Vendredi · Courcelles', c: '#c8692b', qui: '', dep: '11:00', j: [5], cr: null, lim: null, arr: 0, cmd: '—', on: false },
  ];
  const jours = L => `<span class="jours">${'LMMJVSD'.split('').map((x, i) => L.includes(i + 1) ? `<b>${x}</b>` : `<span>${x}</span>`).join('')}</span>`;
  const S = [
    ['Lunchroom', 'bd Tirou 45, 6000 Charleroi', 1, 'Lunchroom Hainaut Assurances', 5],
    ['Zoning, salle 2', 'rue de la Station 14, 6040 Jumet', 1, 'Horizon · Jumet', 5],
    ['Accueil Biolab', 'rue Clément Ader 8, 6041 Gosselies', 1, 'Biolab · labo 2', 3],
    ['Fiduciaire Delvaux', 'chaussée de Bruxelles 210, 6041 Gosselies', 1, 'Fiduciaire Delvaux', 2],
    ['Techni-Sol, atelier', 'rue de l’Industrie 22, 6040 Jumet', 2, 'Techni-Sol · atelier', 4],
    ['Atelier numérique', 'rue de Marcinelle 30, 6000 Charleroi', 0, 'Atelier numérique', null],
  ];
  const B = [
    ['Lunchroom Hainaut Assurances', 'Hainaut Assurances', 'Lunchroom', 42, 'Active'],
    ['Horizon · Jumet', 'Centre de formation Horizon', 'Zoning, salle 2', 18, 'Active'],
    ['Fiduciaire Delvaux', 'Fiduciaire Delvaux & associés', 'Fiduciaire Delvaux', 9, 'Active'],
    ['Techni-Sol · atelier', 'Techni-Sol SRL', 'Techni-Sol, atelier', 14, 'Active'],
    ['Atelier numérique', 'Atelier numérique Charleroi', 'Atelier numérique', 6, 'Active'],
    ['Bureau Lambot', 'Bureau d’études Lambot', null, 3, 'En attente'],
    ['Biolab · labo 2', 'Biolab Hainaut', 'Accueil Biolab', 11, 'Active'],
  ];
  const M = [
    ['Marie Dupont', 'marie.dupont@hainaut-assurances.be', 'Lunchroom Hainaut Assurances', 'Direction', true, 'B2B'],
    ['Jean Lambert', '+32 471 22 18 40', 'Lunchroom Hainaut Assurances', 'Comptabilité', true, ''],
    ['Sophie Renard', 'sophie.renard@hainaut-assurances.be', 'Lunchroom Hainaut Assurances', 'Sinistres', false, ''],
    ['Thomas Peeters', '+32 478 90 12 33', 'Horizon · Jumet', 'Formateurs', true, ''],
    ['Julie Simon', 'julie.simon@horizon-formation.be', 'Horizon · Jumet', 'Accueil', true, ''],
    ['Nicolas Claes', '+32 495 61 07 28', 'Techni-Sol · atelier', 'Atelier', true, ''],
    ['Camille Leroy', 'c.leroy@delvaux.be', 'Fiduciaire Delvaux', 'Comptabilité', true, 'B2B'],
    ['Pierre Hermans', '+32 486 33 51 02', 'Biolab · labo 2', 'Labo 2', true, 'bloqué'],
    ['Sarah Mertens', 'sarah@atelier-numerique.be', 'Atelier numérique', '', false, ''],
    ['Antoine Jacobs', '+32 472 18 66 90', 'Bureau Lambot', 'Direction', false, ''],
  ];
  const tNom = id => (T.find(t => t.id === id) || {}).nom;
  const selTournee = id => `<select class="ml-sel${id ? '' : ' ml-ko'}">${id ? `<option>${tNom(id)}</option>` : '<option>Aucune tournée</option>'}</select>`;

  function rail(v) {
    const R = document.getElementById('db-rail');
    let g = R.querySelector('.ml-groupe');
    const journee = [...R.querySelectorAll('.sidebar__group')].find(x => { const l = x.querySelector('.sidebar__group-label'); return l && l.textContent.trim() === 'La journée'; });
    if (!g) { g = document.createElement('div'); g.className = 'sidebar__group ml-groupe'; journee.after(g); }
    R.querySelectorAll('.sidebar__item.is-active').forEach(x => { x.classList.remove('is-active'); x.removeAttribute('aria-current'); });
    const on = v === 'tournee' ? 'tournees' : v;
    g.innerHTML = '<div class="sidebar__group-label">Livraison</div>' + ENTREES.map(([k, l, i, n]) => `<button type="button" class="sidebar__item${k === on ? ' is-active' : ''}"${k === on ? ' aria-current="page"' : ''}>${svg(ICO[i])}<span class="sidebar__item-label">${l}</span>${n ? `<span class="sidebar__count">${n}</span>` : ''}</button>`).join('');
    // Le rail défile jusqu'à « La journée » : la journée, puis la livraison.
    const lab = journee.querySelector('.sidebar__group-label');
    let s = lab.parentElement; while (s && s !== document.body && !(s.scrollHeight > s.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(s).overflowY))) { s = s.parentElement; }
    if (s && s !== document.body) { s.scrollTop += lab.getBoundingClientRect().top - s.getBoundingClientRect().top - 12; }
  }
  function page(titre, corps) {
    const d = document.getElementById('dash');
    if (kicker === null) { const k = d.querySelector('.kk'); kicker = k ? k.textContent : ''; }
    document.querySelectorAll('.ml-fond, .ml-tir').forEach(x => x.remove());
    d.innerHTML = `<div class="db-nav db-nav--rail db-nav--seul"><div class="db-vt"><div class="kk">${kicker}</div><h1>${titre}</h1></div></div><div class="ml">${corps}</div>`;
    window.scrollTo(0, 0);
  }

  function tournees() {
    const lignes = T.map(t => `<tr class="row-link${t.id === 1 && tournees.sel ? ' is-sel' : ''}"><td><div class="nom"><i style="background:${t.c}"></i><div>${t.nom}<span class="sub">${t.qui || 'ni véhicule ni livreur'}</span></div></div></td>
      <td>${t.dep}</td><td>${jours(t.j)}</td><td>${t.cr || '<span class="ml-ko">horaires à donner</span>'}</td><td>${t.lim || '—'}</td><td class="num">${t.arr}</td><td class="num">${t.cmd}</td><td>${t.on ? '<span class="ml-ok">Active</span>' : '<span class="ml-faible">Inactive</span>'}</td></tr>`).join('');
    return `<div class="ml-tete"><label class="ml-champ">Jour de livraison <input type="text" value="jeu. 03/12/2026" style="width:130px"></label><span class="sp"></span>
        <button type="button" class="btn">${svg(ICO.imp)}Imprimer le plan</button><button type="button" class="btn btn--primary">${svg(ICO.plus)}Nouvelle tournée</button></div>
      <div class="ml-res"><b>2 tournées actives</b> · 5 arrêts · ce jeudi : <b>31 commandes</b> à livrer, toutes affectées</div>
      <section class="card"><div class="table-scroll"><table class="ds-table"><thead><tr><th>Tournée</th><th>Départ</th><th>Jours</th><th>Créneau</th><th>Commander avant</th><th class="num">Arrêts</th><th class="num">Commandes ce jour</th><th>État</th></tr></thead><tbody>${lignes}</tbody></table></div></section>
      <section class="card"><h2>Fermetures à venir</h2><div class="table-scroll"><table class="ds-table"><thead><tr><th>Date</th><th>Tournée</th><th>Raison</th></tr></thead><tbody>
        <tr><td>mar. 08/12/2026</td><td>Matin · Jumet</td><td>Livreur absent</td></tr>
        <tr><td>ven. 25/12/2026</td><td>Toutes</td><td>Jour férié · Noël</td></tr>
        <tr><td>ven. 01/01/2027</td><td>Toutes</td><td>Jour férié</td></tr></tbody></table></div>
        <div class="pied"><button type="button" class="linklike">Ajouter une fermeture</button></div></section>`;
  }
  function tiroir() {
    const t = T[0];
    const h = [['Lundi', '12:00 – 13:30', '16:00 la veille', 40], ['Mardi', '12:00 – 13:30', '16:00 la veille', 40], ['Mercredi', '12:00 – 13:30', '16:00 la veille', 40], ['Jeudi', '12:00 – 13:30', '16:00 la veille', 40], ['Vendredi', '12:00 – 13:00', '16:00 la veille', 30]];
    const a = [['Lunchroom', 'bd Tirou 45, Charleroi', 'Lunchroom Hainaut Assurances', '11:42', 9], ['Zoning, salle 2', 'rue de la Station 14, Jumet', 'Horizon · Jumet', '12:05', 6], ['Accueil Biolab', 'rue Clément Ader 8, Gosselies', 'Biolab · labo 2', '12:21', 5], ['Fiduciaire Delvaux', 'chaussée de Bruxelles 210, Gosselies', 'Fiduciaire Delvaux', '12:33', 3]];
    const f = document.createElement('div'); f.className = 'ml-fond'; document.body.appendChild(f);
    const d = document.createElement('aside'); d.className = 'ml-tir'; d.setAttribute('aria-label', t.nom);
    d.innerHTML = `<button type="button" class="btn btn--sm btn--icon x" aria-label="Fermer">${svg(ICO.x)}</button>
      <div><h3><i style="background:${t.c}"></i>${t.nom}</h3><div class="sous">Départ 11:15 du magasin, retour au magasin · ${t.qui} · ${jours(t.j)}</div></div>
      <div class="acts"><button type="button" class="btn">Modifier</button><button type="button" class="btn">Calculer l’itinéraire</button><button type="button" class="btn">${svg(ICO.imp)}Feuille de route</button></div>
      <div><h4>Ce jeudi 03/12</h4><div class="ml-kv"><div>Distance<b>38,4 km</b></div><div>Trajet<b>1 h 12</b></div><div>Retour<b>13:04</b></div><div>Coût<b>24,20 €</b></div></div></div>
      <div><h4>Les arrêts, dans l’ordre</h4><table><thead><tr><th></th><th>Site</th><th>Bureau</th><th class="num">Arrivée</th><th class="num">Commandes</th></tr></thead><tbody>
        ${a.map((x, i) => `<tr><td class="ml-faible">${i + 1}</td><td>${x[0]}<span class="sub">${x[1]}</span></td><td>${x[2]}</td><td class="num">${x[3]}</td><td class="num">${x[4]}</td></tr>`).join('')}</tbody></table></div>
      <div><h4>Horaires</h4><table><thead><tr><th>Jour</th><th>Créneau</th><th>Commander avant</th><th class="num">Commandes max.</th></tr></thead><tbody>
        ${h.map(x => `<tr><td>${x[0]}</td><td>${x[1]}</td><td>${x[2]}</td><td class="num">${x[3]}</td></tr>`).join('')}</tbody></table></div>
      <div class="ligne"><h4>Zone et limites</h4>6000, 6001, 6040, 6041 · 40 commandes, 12 bureaux au plus · 5,00 € + 0,50 € le km</div>`;
    document.body.appendChild(d);
  }
  function sites() {
    const lignes = S.map(s => `<tr><td>${s[0]}</td><td>${s[1]}</td><td>${selTournee(s[2])}</td><td>${s[3]}</td><td class="num">${s[4] == null ? '—' : s[4] + ' min'}</td></tr>`).join('');
    return `<div class="ml-tete"><div class="ml-res"><b>6 sites</b> · <span class="ml-ko">1 sans tournée active</span> : ses bureaux ne sont pas livrés</div><span class="sp"></span><button type="button" class="btn btn--primary">${svg(ICO.plus)}Nouveau site</button></div>
      <section class="card"><div class="table-scroll"><table class="ds-table"><thead><tr><th>Site</th><th>Adresse</th><th>Tournée</th><th>Bureaux</th><th class="num">Sur place</th></tr></thead><tbody>${lignes}</tbody></table></div>
        <div class="pied">Changer la tournée d’un site le déplace d’une tournée à l’autre, dans TF Buddy.</div></section>`;
  }
  function bureaux() {
    const siteT = n => { const s = S.find(x => x[0] === n); return s ? s[2] : null; };
    const lignes = B.map(b => { const t = b[2] ? siteT(b[2]) : null;
      return `<tr class="row-link"><td>${b[0]}<span class="sub">${b[1]}</span></td><td><select class="ml-sel${b[2] ? '' : ' ml-ko'}"><option>${b[2] || 'Choisir un site'}</option></select></td>
        <td>${!b[2] ? '—' : t ? tNom(t) : '<span class="ml-ko">aucune tournée</span>'}</td><td class="num">${b[3]}</td><td>${b[4] === 'Active' ? '<span class="ml-ok">Active</span>' : '<span class="ml-faible">En attente</span>'}</td></tr>`; }).join('');
    return `<div class="ml-tete"><div class="ml-res"><b>7 bureaux</b> · <span class="ml-ko">1 sans site</span> · <span class="ml-ko">1 dont le site n’a pas de tournée</span></div><span class="sp"></span><button type="button" class="btn btn--primary">${svg(ICO.plus)}Ajouter un bureau</button></div>
      <section class="card"><div class="table-scroll"><table class="ds-table"><thead><tr><th>Bureau</th><th>Site de livraison</th><th>Tournée</th><th class="num">Personnes</th><th>Livraison</th></tr></thead><tbody>${lignes}</tbody></table></div>
        <div class="pied">Un clic ouvre la fiche du bureau, comme aujourd’hui. Plus bas, sans changement : le formulaire d’inscription des bureaux, ce que voient vos clients, les demandes hors zone.</div></section>`;
  }
  function membres() {
    const lignes = M.map(m => `<tr class="row-link"><td>${m[0]}<span class="sub">${m[1]}</span></td><td>${m[2]}</td><td>${m[3] || '<span class="ml-faible">—</span>'}</td><td>${m[4] ? 'Oui' : '<span class="ml-faible">Non</span>'}</td><td>${m[5] === 'bloqué' ? '<span class="ml-ko">Bloqué</span>' : m[5] || '<span class="ml-faible">—</span>'}</td></tr>`).join('');
    return `<div class="ml-tete"><label class="ml-champ ml-cherche"><input type="text" placeholder="Nom, e-mail, téléphone"></label><label class="ml-champ"><select><option>Tous les bureaux</option></select></label><span class="sp"></span><button type="button" class="btn btn--primary">${svg(ICO.plus)}Ajouter une personne</button></div>
      <div class="ml-res"><b>103 personnes</b> dans 7 bureaux · 4 sans livraison au bureau</div>
      <section class="card"><div class="table-scroll"><table class="ds-table"><thead><tr><th>Personne</th><th>Bureau</th><th>Département</th><th>Livrée au bureau</th><th>Compte</th></tr></thead><tbody>${lignes}</tbody></table></div>
        <div class="pied">10 sur 103 · un clic : sa fiche (bureau, département, livraison au bureau, compte B2B ou bloqué).</div></section>`;
  }

  function monter(v) {
    rail(v);
    if (v === 'tournees' || v === 'tournee') { tournees.sel = v === 'tournee'; page('Tournées', tournees()); if (v === 'tournee') { tiroir(); } }
    else if (v === 'sites') { page('Sites de livraison', sites()); }
    else if (v === 'bureaux') { page('Bureaux', bureaux()); }
    else { page('Clients des bureaux', membres()); }
    return v;
  }
  return { monter };
})();
