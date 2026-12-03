/* Franchisés Master — la coque des maquettes : le rail du cockpit (recopié de navDef, shared/public/assets/js/app.js,
   état du 03/12/2026), la carte des codes postaux, les nombres. Les données : donnees.js (generer.cjs). */
const RAIL = [
  ['Pilotage', [['resultatJour', 'Résultat'], ['demandes', 'Demandes des franchisés'], ['taches', 'Tâches & contrôles']]],
  ['Franchisés', [['fiche', 'Fiche & scoring'], ['visites', 'Visites'], ['fcc', 'Formations continues'], ['budget', 'Budget'], ['ventes', 'Équipe & ventes'], ['audits', 'Audit fournisseurs']]],
  ['Vérification', [['flux', 'Flux & poubelle'], ['matieres', 'Matières & inventaires']]],
  ['Complétude ERP', [['completude', 'Jauges de complétude'], ['catSections', 'Catégories et sections'], ['verifRecettes', 'Recettes à corriger'], ['paramProduits', 'Paramétrage produits']]],
  ['Produits', [['catalogue', 'Catalogue'], ['planogramme', 'Comptoir'], ['benchmark', 'Benchmark'], ['promotions', 'Promotions']]],
  ['Marque & marketing', [['fonds', 'Fonds & Royalties'], ['google', 'Présence Google'], ['mktObjectifs', 'Objectifs produits'], ['md', 'MétaDonnée']]],
  ['Outils magasin', [['tablette', 'Tablette vendeuses'], ['coachs', 'Assistant · coachs'], ['primes', 'Primes']]],
  ['Administration', [['parametres', 'Paramètres'], ['reporting', 'Reporting automatisé'], ['journal', 'Journal & diagnostic']]],
  ['Applications', [['caisse', 'Caisse ↗'], ['autocontrole', 'Autocontrôle qualité ↗'], ['commercial', 'Commercial ↗'], ['employe', 'Application employé ↗'], ['formation', 'Formation ↗'], ['manuels', 'Catalogue des manuels ↗']]]
];
// Ce que la marque voit : deux entrées, dans une section à elle, juste sous « Franchisés ». Rémunération = la redevance
// du mois et les actions fantômes (la valeur du réseau).
const RAIL_MASTER = ['Franchisés Master', [['masterZones', 'Zones & cheptels'], ['masterRedevances', 'Rémunération']]];

function rail(actif, apres) {
  const secs = apres ? [RAIL[0], RAIL[1], RAIL_MASTER, ...RAIL.slice(2)] : RAIL;
  return `<aside class="rail"><div class="logo">L'ATELIER<small>SUCRÉ · SALÉ · À EMPORTER</small></div><div class="pr">PILOTAGE RÉSEAU</div>
    <div class="cherche">Rechercher partout…</div>` + secs.map((s) => `<div class="${s === RAIL_MASTER ? 'bloc-neuf' : ''}"><div class="sec">${s[0]}</div>`
      + s[1].map((it) => `<div class="it ${it[0] === actif ? 'on' : ''}">${it[1]}</div>`).join('') + '</div>').join('') + '</aside>';
}
function coque(actif, apres, corps, opts) {
  opts = opts || {};
  document.body.innerHTML = `<div class="app">${rail(actif, apres)}<main>
    <div class="bar"><span class="et">${opts.kicker || 'Vue marque'}</span><span class="sp"></span>${opts.boutons || ''}</div>
    ${corps}</main></div>`;
}

/* --- les nombres --- */
const nf = (n) => Math.round(n).toLocaleString('fr-BE').replace(/ | |\./g, ' ');
const eur = (n) => nf(n) + ' €';
const keur = (n) => (n >= 1e6 ? virg((n / 1e6).toFixed(2)) + ' M€' : nf(n / 1000) + ' k€');
const pct = (n) => String(n).replace('.', ',') + ' %';
const virg = (n) => String(n).replace('.', ',');
const MOIS = { '2026-11': 'novembre 2026' };
const M = (nom) => FM.magasins.find((m) => m.nom === nom);
const MS = (id) => FM.masters.find((m) => m.id === id);

/* --- la carte : les codes postaux du CRM, les zones des Masters, les zones de chalandise des magasins ---
   o.masters : ids à peindre · o.chalandise : bool · o.focus : id du Master à cadrer · o.edition : id du Master en édition */
function carte(o) {
  o = o || {};
  const pein = {};
  for (const ms of FM.masters) { if ((o.masters || []).includes(ms.id)) { for (const cp of ms.cps) { pein[cp] = ms; } } }
  const fond = FM.fond.map((c) => {
    const ms = pein[c.cp];
    if (o.edition && ms && ms.id === o.edition) { return `<path d="${c.d}" fill="${ms.fond.replace(/[\d.]+\)$/, '.34)')}" stroke="#fff" stroke-width=".9"><title>${c.cp} ${c.commune}</title></path>`; }
    if (ms) { return `<path d="${c.d}" fill="${ms.fond}" stroke="${ms.fond}" stroke-width=".6"/>`; }
    return `<path d="${c.d}" fill="#F4EFE8" stroke="#E1D8CC" stroke-width=".6"/>`;
  }).join('');
  const bords = FM.masters.filter((ms) => (o.masters || []).includes(ms.id))
    .map((ms) => `<path id="bord-${ms.id}" d="${ms.bord}" fill="none" stroke="${ms.couleur}" stroke-width="${o.edition === ms.id ? 2.6 : 2}" stroke-linecap="round"/>`).join('');
  const mags = FM.magasins.filter((m) => !o.focus || m.master === o.focus);
  const chal = o.chalandise ? mags.map((m) => `<path d="${m.chalandiseBord}" fill="none" stroke="#3a3530" stroke-opacity=".7" stroke-width="1.3" stroke-dasharray="4 3"/>`).join('') : '';
  const pts = mags.map((m) => {
    const c = m.master ? MS(m.master).couleur : '#7a736a';
    return `<circle cx="${m.xy[0]}" cy="${m.xy[1]}" r="6.5" fill="${c}" stroke="#fff" stroke-width="2.2"/>
      <text x="${m.xy[0] + 10}" y="${m.xy[1] + 4}" font-size="12.5" font-weight="700" fill="#1c1a17" paint-order="stroke" stroke="#fff" stroke-width="3.5">${m.nom}</text>`;
  }).join('');
  const rep = FM.reperes.map((r) => `<text x="${r.xy[0]}" y="${r.xy[1]}" font-size="10" fill="#9a9187" text-anchor="middle" paint-order="stroke" stroke="#FBF9F5" stroke-width="3">${r.n}</text>`).join('');
  return `<svg class="svgcarte" data-focus="${o.focus || ''}" viewBox="0 0 ${FM.largeur} ${FM.hauteur}" xmlns="http://www.w3.org/2000/svg" font-family="Gotham, system-ui, sans-serif">${fond}${bords}${rep}${chal}${pts}</svg>`;
}
/** Cadre chaque carte sur la zone de son Master (data-focus), avec une marge. */
function cadrer() {
  document.querySelectorAll('svg.svgcarte[data-focus]').forEach((s) => {
    const id = s.getAttribute('data-focus'); if (!id) { return; }
    const b = s.querySelector('#bord-' + id).getBBox(), m = 28;
    s.setAttribute('viewBox', `${b.x - m} ${b.y - m} ${b.width + 2 * m} ${b.height + 2 * m}`);
  });
}
const legende = (avecMasters, horsZone = true) => `<div class="leg">${avecMasters ? FM.masters.map((ms) => `<span><i style="background:${ms.fond};border:2px solid ${ms.couleur}"></i>zone de ${ms.court}</span>`).join('') : ''}
  <span><i class="tir"></i>zone de chalandise du magasin (CRM)</span>${horsZone ? '<span><i style="background:#7a736a;border-radius:50%;width:10px"></i>magasin hors zone Master</span>' : ''}</div>`;

/* --- les critères et leurs paliers (réglables : f-reglages.html) --- */
const C = (k) => FM.criteres.find((c) => c.k === k);
/** « ≥ 100 % → 100 % · ≥ 90 % → 90 % … », ou « note ≥ 4,5 » quand le critère est en tout ou rien. */
const paliersTxt = (c) => (c.paliers.length === 1 && c.paliers[0][1] === 100
  ? `${c.k === 'google' ? 'note ' : ''}≥ ${virg(c.paliers[0][0])}${c.unite}`
  : c.paliers.map(([s, p]) => `≥ ${virg(s)}${c.unite} → ${p} %`).join(' · '));
const reglesTxt = () => FM.criteres.map((c) => `${c.nom} ${c.poids} % (${paliersTxt(c)})`).join(' · ');
/** La case d'un critère : la mesure, et dessous les points gagnés sur le poids. Vert : toute la part ; or : une partie ; rouge : rien. */
const crit = (m, k, txt) => {
  const o = m.obtenu[k], cls = o === 100 ? 'ok' : (o > 0 ? 'part' : 'ko');
  return `<td class="${cls}">${txt}<small>${virg(m.points[k])} / ${C(k).poids}</small></td>`;
};
