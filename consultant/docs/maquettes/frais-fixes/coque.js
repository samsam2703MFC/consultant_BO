/* Frais fixes — la coque : le rail du cockpit (navDef, shared/public/assets/js/app.js, état du 05/12/2026) et les nombres. */
const RAIL = [
  ['Pilotage', [['resultatJour', 'Résultat'], ['demandes', 'Demandes des franchisés'], ['taches', 'Tâches & contrôles']]],
  ['Franchisés', [['fiche', 'Fiche & scoring'], ['visites', 'Visites'], ['fcc', 'Formations continues'], ['budget', 'Budget'], ['ventes', 'Équipe & ventes'], ['audits', 'Audit fournisseurs']]],
  ['Franchisés Master', [['mz', 'Zones & cheptels'], ['mr', 'Rémunération'], ['mv', 'Vue du Master'], ['mro', 'Le rôle du Master']]],
  ['Vérification', [['flux', 'Flux & poubelle'], ['matieres', 'Matières & inventaires'], ['fraisFixes', 'Frais fixes']]],
  ['Complétude ERP', [['completude', 'Jauges de complétude'], ['catSections', 'Catégories et sections'], ['verifRecettes', 'Recettes à corriger'], ['paramProduits', 'Paramétrage produits']]],
  ['Produits', [['catalogue', 'Catalogue'], ['planogramme', 'Comptoir'], ['benchmark', 'Benchmark'], ['promotions', 'Promotions']]],
  ['Marque & marketing', [['fonds', 'Fonds & Royalties'], ['google', 'Présence Google'], ['mktObjectifs', 'Objectifs produits'], ['md', 'MétaDonnée']]]
];
function coque(onglet, corps, boutons) {
  const rail = `<aside class="rail"><div class="logo">L'ATELIER<small>SUCRÉ · SALÉ · À EMPORTER</small></div><div class="pr">PILOTAGE RÉSEAU</div>
    <div class="cherche">Rechercher partout…</div>` + RAIL.map((s) => `<div class="sec">${s[0]}</div>` + s[1].map((it) => `<div class="it ${it[0] === 'fraisFixes' ? 'on' : ''}">${it[1]}</div>`).join('')).join('') + '</aside>';
  const onglets = ['Réseau', ...MAG.map((m) => m.nom)].map((n) => `<span class="${n === onglet ? 'on' : ''}">${n}</span>`).join('');
  document.body.innerHTML = `<div class="app">${rail}<main>
    <div class="bar"><span class="onglets">${onglets}</span><span class="sp"></span><span class="b sel">Novembre 2026</span>${boutons || ''}</div>
    ${corps}</main></div>`;
}
const nf = (n) => Math.round(n).toLocaleString('fr-FR').replace(/\s/g, ' ');
const eur = (n) => nf(n) + ' €';
const pct = (n) => n.toFixed(1).replace('.', ',') + ' %';
const rep = (n) => String(n).replace('.', ',') + ' %';
