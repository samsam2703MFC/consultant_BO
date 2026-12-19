#!/usr/bin/env node
/*
 * L'écran « Usage des portails » (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md,
 * « L'écran Usage des portails ») : la fonction pure `usageLignes` de shared/public/assets/js/usage-portails.js
 * (module ES, chargé ici dans `vm` sans ses `export`), qui range les écrans comptés sous les entrées du rail déclaré ;
 * puis, en texte, le branchement dans app.js et templates.js. Sans dépendance.
 *
 *   node shared/bin/tests_usage_ecran.cjs   (0 : tout passe ; 1 : la liste des échecs)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const racine = path.join(__dirname, '..', '..');
const lire = (f) => { try { return fs.readFileSync(path.join(racine, f), 'utf8'); } catch (e) { return ''; } };
const source = lire('shared/public/assets/js/usage-portails.js');
const app = lire('shared/public/assets/js/app.js');
const tpl = lire('shared/public/assets/js/templates.js');

const echecs = [];
let n = 0;
function essai(nom, f) {
  n++;
  try { f(); } catch (e) { echecs.push(nom + ' — ' + e.message); }
}
function vrai(c, msg) { if (!c) { throw new Error(msg); } }
function egal(a, b, msg) { if (a !== b) { throw new Error(msg + ' : attendu ' + JSON.stringify(b) + ', reçu ' + JSON.stringify(a)); } }

/** Le module chargé sans ses `export` : ce qu'il exporte, ou {} s'il manque. */
function charger() {
  if (!source) { return {}; }
  const noms = [];
  const code = source.replace(/^export\s+(function|const)\s+([A-Za-z0-9_$]+)/gm, (m, k, nom) => { noms.push(nom); return k + ' ' + nom; });
  const ctx = {};
  vm.runInNewContext(code + '\n;this.__exports = {' + noms.join(',') + '};', ctx);
  return ctx.__exports || {};
}
const M = charger();
const usageLignes = M.usageLignes || (() => { throw new Error('usageLignes absente de usage-portails.js'); });
const ligne = (l, id) => l.find((x) => x.id === id && x.groupe !== 'Hors du rail');

const RAIL = [
  { id: 'flux', label: 'Flux & poubelle', groupe: 'Contrôle des données', ecrans: ['verifFlux', 'verifFuites'] },
  { id: 'fraisFixes', label: 'Frais fixes', groupe: 'Contrôle des données', ecrans: [] },
];
const ECRANS = [
  { ecran: 'verifFlux', total: 5, personnes: 2, dernier: '2026-12-15' },
  { ecran: 'verifFuites', total: 1, personnes: 1, dernier: '2026-12-16' },
  { ecran: 'diagnostic', total: 3, personnes: 1, dernier: '2026-12-10' },
];

essai('usage-portails.js existe et exporte usageLignes', () => {
  vrai(source, 'shared/public/assets/js/usage-portails.js manque');
  egal(typeof M.usageLignes, 'function', 'usageLignes');
});

essai('une entrée à onglets additionne ses écrans, chaque onglet en ligne', () => {
  const l = usageLignes(RAIL, ECRANS);
  const flux = ligne(l, 'flux');
  vrai(flux, 'entrée flux absente');
  egal(flux.total, 6, 'flux.total');
  egal(flux.label, 'Flux & poubelle', 'flux.label');
  egal(flux.groupe, 'Contrôle des données', 'flux.groupe');
  egal(flux.onglets.length, 2, 'onglets de flux');
  egal(flux.onglets.find((o) => o.ecran === 'verifFlux').total, 5, 'onglet verifFlux');
  egal(flux.onglets.find((o) => o.ecran === 'verifFuites').total, 1, 'onglet verifFuites');
  egal(flux.dernier, '2026-12-16', 'flux.dernier (le plus récent des onglets)');
  vrai(flux.personnes >= 2, 'flux.personnes au moins 2');
});

essai('une entrée sans écrans compte par son id ; jamais ouverte → 0', () => {
  const l = usageLignes(RAIL, ECRANS);
  const ff = ligne(l, 'fraisFixes');
  vrai(ff, 'entrée fraisFixes absente');
  egal(ff.total, 0, 'fraisFixes.total');
  egal(ff.personnes, 0, 'fraisFixes.personnes');
  egal(ff.dernier, null, 'fraisFixes.dernier');
  egal(ff.onglets.length, 0, 'fraisFixes sans onglets');
});

essai('un écran compté qu’aucune entrée ne porte va « Hors du rail », en dernier', () => {
  const l = usageLignes(RAIL, ECRANS);
  const hors = l.filter((x) => x.groupe === 'Hors du rail');
  egal(hors.length, 1, 'lignes hors du rail');
  egal(hors[0].id, 'diagnostic', 'id hors du rail');
  egal(hors[0].total, 3, 'total hors du rail');
  egal(l[l.length - 1].groupe, 'Hors du rail', 'le groupe Hors du rail vient en dernier');
});

essai('une entrée dont les écrans sont [id] (rail rangé par le serveur) compte son id, sans onglet', () => {
  const l = usageLignes([{ id: 'diagnostic', label: 'Diagnostic API', groupe: 'Admin', ecrans: ['diagnostic'] }], ECRANS);
  egal(ligne(l, 'diagnostic').total, 3, 'diagnostic.total');
  egal(ligne(l, 'diagnostic').onglets.length, 0, 'pas d’onglet pour un seul écran qui est l’entrée');
});

essai('autre portail : le préfixe <portail>- est retiré avant de rapprocher', () => {
  const l = usageLignes([{ id: 'accueil', label: 'Accueil', groupe: 'Formation', ecrans: ['accueil'] }],
    [{ ecran: 'formation-accueil', total: 4, personnes: 2, dernier: '2026-12-17' },
      { ecran: 'formation-quiz', total: 2, personnes: 1, dernier: '2026-12-01' }], 'formation');
  egal(ligne(l, 'accueil').total, 4, 'accueil.total');
  const hors = l.filter((x) => x.groupe === 'Hors du rail');
  egal(hors.length, 1, 'quiz hors du rail');
  egal(hors[0].id, 'quiz', 'id sans préfixe');
});

essai('le rail tel que le rend GET /ecrans/vues : un objet par id, rangé par ordre', () => {
  const objet = {
    fraisFixes: { label: 'Frais fixes', groupe: 'Contrôle des données', ecrans: ['fraisFixes'], ordre: 1, vu: '2026-12-17' },
    flux: { label: 'Flux & poubelle', groupe: 'Contrôle des données', ecrans: ['verifFlux', 'verifFuites'], ordre: 0, vu: '2026-12-17' },
    accueil: { label: 'Accueil', groupe: 'Quotidien', ecrans: [], ordre: 2, vu: '2026-12-17' },
  };
  const l = usageLignes(objet, ECRANS);
  egal(ligne(l, 'flux').total, 6, 'flux.total');
  egal(ligne(l, 'fraisFixes').total, 0, 'fraisFixes.total');
  egal(l[0].groupe, 'Contrôle des données', 'les groupes suivent l’ordre du rail');
  egal(l.filter((x) => x.groupe !== 'Hors du rail').length, 3, 'trois entrées');
  egal(usageLignes({}, []).length, 0, 'rail vide, rien compté : aucune ligne');
  egal(usageLignes(null, null).length, 0, 'réponse absente : aucune ligne');
});

essai('dans un groupe, les entrées se rangent par ouvertures', () => {
  const l = usageLignes([
    { id: 'a', label: 'A', groupe: 'G', ecrans: [] },
    { id: 'b', label: 'B', groupe: 'G', ecrans: [] },
    { id: 'c', label: 'C', groupe: 'H', ecrans: [] },
  ], [{ ecran: 'b', total: 9 }, { ecran: 'a', total: 2 }, { ecran: 'c', total: 50 }]);
  egal(l.map((x) => x.id).join(','), 'b,a,c', 'ordre');
});

// L'id d'une entrée compte toujours parmi ses écrans (17/12/2026, relecture de la tâche 8) : « Tous les postes » du back
// office de Troop déclare les pages des postes en écrans, et sa propre page (agents-postes) ne doit pas tomber « Hors du
// rail ». Une entrée à onglets du Pilotage, dont l'id n'est jamais compté, n'a pas de ligne de plus.
essai('l’id d’une entrée à écrans compte avec eux (Tous les postes), en onglet à son nom', () => {
  const l = usageLignes([{ id: 'postes', label: 'Tous les postes', groupe: 'Les postes', ecrans: ['poste-assistant', 'poste-acheteur'] }],
    [{ ecran: 'agents-postes', total: 5, personnes: 1, dernier: '2026-12-17' }, { ecran: 'agents-poste-assistant', total: 2, personnes: 1, dernier: '2026-12-16' }], 'agents');
  egal(ligne(l, 'postes').total, 7, 'Tous les postes : sa page et celles des postes');
  egal(l.filter((x) => x.groupe === 'Hors du rail').length, 0, 'rien hors du rail');
  const o = ligne(l, 'postes').onglets;
  egal(o.length, 3, 'sa page, puis les deux postes');
  egal(o[0].ecran, 'postes', 'sa page en tête (5)');
  egal(o[0].label, 'Tous les postes', 'au nom de l’entrée');
  egal(o.find((x) => x.ecran === 'poste-acheteur').total, 0, 'un poste jamais ouvert reste à 0');
});
essai('une entrée à onglets dont l’id n’est pas compté (Pilotage) : pas de ligne de plus', () => {
  const l = usageLignes([{ id: 'master', label: 'Franchisés Master', groupe: 'Franchisés', ecrans: ['masterZones', 'masterRemu'] }],
    [{ ecran: 'masterZones', total: 3 }]);
  egal(ligne(l, 'master').total, 3, 'master.total');
  egal(ligne(l, 'master').onglets.map((x) => x.ecran).join(','), 'masterZones,masterRemu', 'ses deux onglets seulement');
});
essai('l’id déclaré parmi les écrans (completude « Jauges ») reste un onglet, même à 0, sous son nom d’écran', () => {
  const l = usageLignes([{ id: 'completude', label: 'Complétude ERP', groupe: 'Contrôle des données', ecrans: ['completude', 'catSections', 'verifRecettes'] }],
    [{ ecran: 'catSections', total: 4 }]);
  const o = ligne(l, 'completude').onglets;
  egal(o.length, 3, 'ses trois onglets');
  const j = o.find((x) => x.ecran === 'completude');
  vrai(j, 'l’onglet completude est là');
  egal(j.total, 0, 'à 0');
  egal(j.label, undefined, 'sous son nom d’écran (pas le libellé de l’entrée)');
});
essai('l’id non déclaré, jamais ouvert : pas de ligne d’onglet', () => {
  const l = usageLignes([{ id: 'postes', label: 'Tous les postes', groupe: 'Les postes', ecrans: ['poste-assistant', 'poste-acheteur'] }],
    [{ ecran: 'agents-poste-assistant', total: 2 }], 'agents');
  egal(ligne(l, 'postes').onglets.map((x) => x.ecran).join(','), 'poste-assistant,poste-acheteur', 'les deux postes seulement');
  egal(ligne(l, 'postes').total, 2, 'total');
});
// Les écrans alias d'une entrée (relecture finale, I-1) : anaprod, manque… sous Catalogue. Déclarés avec elle (`ecrans`)
// et nommés à part (`alias`) : comptés sous l'entrée, jamais « Hors du rail » ; une ligne seulement s'ils sont ouverts.
const CATALOGUE = { id: 'catalogue', label: 'Catalogue', groupe: 'Produits',
  ecrans: ['catalogue', 'anaprod', 'manque', 'prixvolume'], alias: ['anaprod', 'manque', 'prixvolume'] };
essai('un écran alias compté va sous son entrée, pas « Hors du rail »', () => {
  const l = usageLignes([CATALOGUE], [{ ecran: 'catalogue', total: 4 }, { ecran: 'anaprod', total: 2, personnes: 1, dernier: '2026-12-16' }]);
  egal(l.filter((x) => x.groupe === 'Hors du rail').length, 0, 'rien hors du rail');
  egal(ligne(l, 'catalogue').total, 6, 'Catalogue : son écran et anaprod');
  egal(ligne(l, 'catalogue').dernier, '2026-12-16', 'dernier');
});
essai('un alias n’a de ligne que s’il est ouvert ; un alias seul jamais ouvert : pas de ligne', () => {
  const l = usageLignes([CATALOGUE], [{ ecran: 'catalogue', total: 4 }, { ecran: 'anaprod', total: 2 }]);
  egal(ligne(l, 'catalogue').onglets.map((x) => x.ecran).join(','), 'catalogue,anaprod', 'catalogue puis anaprod, sans manque ni prixvolume');
  const l0 = usageLignes([CATALOGUE], [{ ecran: 'catalogue', total: 4 }]);
  egal(ligne(l0, 'catalogue').onglets.length, 0, 'aucun alias ouvert : pas de lignes dessous');
});
essai('une entrée à onglets garde ses onglets à 0, ses alias seulement ouverts (Visites)', () => {
  const visites = { id: 'suiviTableau', label: 'Visites', groupe: 'Aujourd’hui',
    ecrans: ['suiviTableau', 'filFranchise', 'suiviMsp', 'suiviTablette'], alias: ['suiviTablette'] };
  const l = usageLignes([visites], [{ ecran: 'suiviMsp', total: 1 }]);
  egal(ligne(l, 'suiviTableau').onglets.map((x) => x.ecran).join(','), 'suiviMsp,suiviTableau,filFranchise', 'les trois onglets, pas l’alias');
  const l2 = usageLignes([visites], [{ ecran: 'suiviTablette', total: 3 }]);
  egal(ligne(l2, 'suiviTableau').total, 3, 'l’alias compte pour l’entrée');
  egal(ligne(l2, 'suiviTableau').onglets[0].ecran, 'suiviTablette', 'l’alias ouvert a sa ligne');
});

// Un acteur vide (relecture finale, M-1) : une ligne comptée sans nom n'est pas une personne.
essai('un acteur vide ou fait d’espaces ne compte pas comme une personne', () => {
  const l = usageLignes(RAIL, ECRANS.map((x) => Object.assign({}, x, { personnes: 0 })), 'pilotage',
    { verifFlux: { '': 4, Sam: 1 }, verifFuites: { '  ': 2 }, diagnostic: { '': 3 } });
  egal(ligne(l, 'flux').personnes, 1, 'Sam seul');
  egal(l.find((x) => x.groupe === 'Hors du rail').personnes, 0, 'hors du rail : personne');
});

// L'export CSV (relecture finale, M-2) : un libellé de bouton ou un nom lu par un tableur ne devient jamais une formule.
essai('usageCsv : guillemets, point-virgule, CRLF, et les formules neutralisées', () => {
  egal(typeof M.usageCsv, 'function', 'usageCsv absente de usage-portails.js');
  const csv = M.usageCsv([['a', 'b"c'], ['=SOMME(A1)', '+1', '-2', '@x', '\tt', '\rr', 'ok=1', ''], []]);
  egal(csv, '"a";"b""c"\r\n"\'=SOMME(A1)";"\'+1";"\'-2";"\'@x";"\'\tt";"\'\rr";"ok=1";""\r\n', 'le CSV');
  egal(M.usageCsv([[12, null]]), '"12";""', 'nombres et vides');
});
essai('app.js : l’export passe par usageCsv', () => {
  vrai(/import\s*\{[^}]*usageCsv[^}]*\}\s*from\s*'\.\/usage-portails\.js'/.test(app), 'import de usageCsv');
  vrai(/const csv = usageCsv\(t\)/.test(app), 'const csv = usageCsv(t)');
});

essai('app.js : un onglet porte son libellé quand il en a un (la page de l’entrée)', () => {
  vrai(/o\.label\s*\|\|\s*nomEcran\(o\.ecran\)/.test(app), 'o.label || nomEcran(o.ecran)');
});

essai('les acteurs, quand on les a, comptent des personnes distinctes sur les onglets', () => {
  const l = usageLignes(RAIL, ECRANS, 'pilotage', { verifFlux: { Sam: 3, Léa: 2 }, verifFuites: { Sam: 1 } });
  egal(ligne(l, 'flux').personnes, 2, 'Sam et Léa');
});

essai('app.js : importe usageLignes, lit /ecrans/vues par portail, et /actions/usage pour le Pilotage seul', () => {
  vrai(/import\s*\{[^}]*usageLignes[^}]*\}\s*from\s*'\.\/usage-portails\.js'/.test(app), 'import de usage-portails.js');
  vrai(/ucCharge\(force, jours, portail\)/.test(app), 'ucCharge(force, jours, portail)');
  vrai(app.includes("'/ecrans/vues?jours=' + n + '&portail='"), 'lecture /ecrans/vues avec portail');
  vrai(/ucPortail/.test(app), 'état ucPortail');
});

essai('le titre et l’onglet disent « Usage des portails »', () => {
  vrai(/usageConsole: \['Usage des portails'/.test(app), 'titre de usageConsole');
  vrai(/\['usageConsole', 'Usage des portails'\]/.test(app), 'onglet de GROUPES.journal');
  vrai(!/'Usage de la console'/.test(app), 'plus de « Usage de la console »');
});

essai('templates.js : le tableau par groupe, sans pastille, 0 en --faint, Hors du rail', () => {
  const i = tpl.indexOf('function tplUsageConsole');
  vrai(i >= 0, 'tplUsageConsole');
  const corps = tpl.slice(i, tpl.indexOf('\nfunction ', i + 10));
  ['Entrée', 'Ouvertures', 'Personnes', 'Dernière ouverture'].forEach((t) => vrai(corps.includes(t), 'colonne ' + t));
  vrai(corps.includes('var(--faint)'), 'total 0 en --faint');
  vrai(corps.includes('ucPortailOpts'), 'sélecteur de portail');
  vrai(corps.includes('ucBoutonsLu'), 'les boutons du Pilotage restent');
});

if (echecs.length) {
  console.log('ÉCHEC — ' + echecs.length + ' sur ' + n + ' :');
  echecs.forEach((e) => console.log('  - ' + e));
  process.exit(1);
}
console.log('OK — ' + n + ' essais (usage des portails)');
