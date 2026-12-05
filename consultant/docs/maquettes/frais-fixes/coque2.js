/* Frais fixes v2 — les deux coques : le cockpit (navDef du 05/12/2026) et le dashboard du magasin (rail abrégé). */
const RAIL = [
  ['Pilotage', ['Résultat', 'Demandes des franchisés', 'Tâches & contrôles']],
  ['Franchisés', ['Fiche & scoring', 'Visites', 'Formations continues', 'Budget', 'Équipe & ventes', 'Audit fournisseurs']],
  ['Franchisés Master', ['Zones & cheptels', 'Rémunération', 'Vue du Master', 'Le rôle du Master']],
  ['Vérification', ['Flux & poubelle', 'Matières & inventaires', 'Frais fixes']],
  ['Complétude ERP', ['Jauges de complétude', 'Catégories et sections', 'Recettes à corriger', 'Paramétrage produits']],
  ['Produits', ['Catalogue', 'Comptoir', 'Benchmark', 'Promotions']],
  ['Marque & marketing', ['Fonds & Royalties', 'Présence Google', 'Objectifs produits', 'MétaDonnée']]
];
const railHtml = (R, actif, cls, sous) => `<aside class="rail ${cls || ''}"><div class="logo">L'ATELIER<small>SUCRÉ · SALÉ · À EMPORTER</small></div><div class="pr">${sous}</div>`
  + (cls ? '' : '<div class="cherche">Rechercher partout…</div>') + R.map((s) => `<div class="sec">${s[0]}</div>` + s[1].map((it) => `<div class="it ${it === actif ? 'on' : ''}">${it}</div>`).join('')).join('') + '</aside>';
function coque(onglet, corps, boutons) {
  const onglets = ['Structure', 'Réseau', ...MAG.map((m) => m.nom)].map((n) => `<span class="${n === onglet ? 'on' : ''}">${n}</span>`).join('');
  document.body.innerHTML = `<div class="app">${railHtml(RAIL, 'Frais fixes', '', 'PILOTAGE RÉSEAU')}<main>
    <div class="bar"><span class="onglets">${onglets}</span><span class="sp"></span>${boutons || ''}</div>${corps}</main></div>`;
}
const RAIL_DASH = [
  ['La journée', ['Opérationnel', 'Commandes', 'Production', 'Tâches', 'Mon équipe']],
  ['Les chiffres', ['Semaine', 'Mois', 'Année', 'Rapports', 'Caisse', 'Factures', 'Trésorerie']],
  ['Vendre', ['Produits', 'Offres', 'Clients', 'Concurrence']],
  ['Achats', ['Matières', 'Commandes fournisseurs', 'Stock et inventaires', 'Réclamations']]
];
function coqueDash(corps, boutons) {
  document.body.innerHTML = `<div class="app">${railHtml(RAIL_DASH, 'Trésorerie', 'dash', 'DASHBOARD MAGASIN')}<main>
    <div class="entete"><div><div class="sur">Atelier by Halle</div><h1>Trésorerie</h1></div>
      <span class="onglets"><span>Trésorerie</span><span class="on">Frais</span><span>Redevances</span></span><span class="sp"></span>
      <span class="b">‹</span><span class="b">novembre 2026</span><span class="b">›</span>${boutons || ''}</div>${corps}</main></div>`;
}
const esp = (s) => s.replace(/\s/g, ' ');
const nf = (n) => esp(Math.round(n).toLocaleString('fr-FR'));
const eur = (n) => nf(n) + ' €';
const n2 = (n) => esp(n.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
const eur2 = (n) => n2(n) + ' €';
const pct = (n) => n.toFixed(1).replace('.', ',') + ' %';
const rep = (n) => String(n).replace('.', ',') + ' %';
const haut = (v, ca, r) => Math.round(1000 * v / ca) / 10 > r;
const segTva = (v) => `<span class="seg"><i class="${v === true ? 'on oui' : ''}">Oui</i><i class="${v === false ? 'on' : ''}">Non</i></span>`;
const segTaux = (t) => `<span class="seg">${[0, 6, 12, 21].map((x) => `<i class="${x === t ? 'on' : ''}">${x} %</i>`).join('')}</span>`;
const segOui = (v) => `<span class="seg"><i class="${v ? 'on oui' : ''}">Oui</i><i class="${v ? '' : 'on'}">Non</i></span>`;
