#!/usr/bin/env node
/*
 * Le rail du Pilotage (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md, annexe) :
 * shared/public/assets/js/app.js est un module ES lié au DOM ; on le lit en texte et on vérifie, sur le bloc `navDef`
 * et sur `GROUPES`, le rangement de la maquette (docs/maquettes/rail-unifie/apres.html) : l'ordre des groupes, les
 * deux entrées à onglets (Franchisés Master, Complétude ERP), et ce qui a quitté le rail. Sans dépendance.
 *
 *   node shared/bin/tests_rail_pilotage.cjs   (0 : tout passe ; 1 : la liste des échecs)
 */
'use strict';
const fs = require('fs');
const path = require('path');

const racine = path.join(__dirname, '..', '..');
const app = fs.readFileSync(path.join(racine, 'shared/public/assets/js/app.js'), 'utf8');
const tpl = fs.readFileSync(path.join(racine, 'shared/public/assets/js/templates.js'), 'utf8');
const index = fs.readFileSync(path.join(racine, 'shared/public/index.html'), 'utf8');

const echecs = [];
let n = 0;
function essai(nom, f) {
  n++;
  try { f(); } catch (e) { echecs.push(nom + ' — ' + e.message); }
}
function vrai(c, msg) { if (!c) { throw new Error(msg); } }

/** Le texte d'un bloc qui commence à `debut` : jusqu'au crochet (ou à l'accolade) qui ferme le premier ouvert. */
function bloc(source, debut) {
  const i = source.indexOf(debut);
  if (i < 0) { return ''; }
  const ouvre = source.slice(i + debut.length - 1, i + debut.length);
  const ferme = { '[': ']', '{': '}' }[ouvre];
  let prof = 0;
  for (let j = i + debut.length - 1; j < source.length; j++) {
    const c = source[j];
    if (c === ouvre) { prof++; }
    if (c === ferme) { prof--; if (prof === 0) { return source.slice(i, j + 1); } }
  }
  return '';
}

const nav = bloc(app, 'const navDef = [');
const groupes = bloc(app, 'const GROUPES = {');

essai('le bloc navDef se lit', () => vrai(nav.length > 200, 'navDef introuvable'));
essai('le bloc GROUPES se lit', () => vrai(groupes.length > 200, 'GROUPES introuvable'));

// Les titres de groupe : une chaîne en tête d'un tableau de groupe, « ['Titre', [ ».
const TITRES = ['Aujourd’hui', 'Franchisés', 'Produits', 'Contrôle des données', 'Marque', 'Outils magasin', 'Administration', 'Applications'];
essai('les huit groupes, du quotidien au rare', () => {
  const lus = [...nav.matchAll(/\[\s*'([^']+)'\s*,\s*\[/g)].map((m) => m[1].replace(/'/g, '’'));
  vrai(JSON.stringify(lus) === JSON.stringify(TITRES), 'lu : ' + JSON.stringify(lus));
});

essai('« Paramètres de l’assistant » a quitté le rail', () => vrai(!/'assistantParametres'/.test(nav), 'assistantParametres encore dans navDef'));
essai('« Commercial ↗ » a quitté le rail', () => vrai(!/ext:\/commercial\//.test(nav), 'ext:/commercial/ encore dans navDef'));
essai('les Applications sans « ↗ » dans leur libellé', () => vrai(!/↗'/.test(nav), 'un libellé finit encore par ↗'));
essai('Franchisés Master, une entrée à onglets', () => vrai(/entree\('master'/.test(nav), "entree('master', …) absente"));
essai('Complétude ERP, une entrée à onglets', () => vrai(/entree\('completude'/.test(nav), "entree('completude', …) absente"));

/** Les écrans d'un groupe de GROUPES, dans l'ordre : « cle: ['Titre', '…', [['ecran', 'Nom'…], …]] ». */
function ecransDe(cle) {
  const b = bloc(groupes.slice(groupes.indexOf('\n      ' + cle + ': [') + 1), cle + ': [');
  vrai(b, 'GROUPES.' + cle + ' absent');
  return { titre: (b.match(/^\w+: \['([^']+)'/) || [])[1], ecrans: [...b.matchAll(/\[\s*'(\w+)'\s*,\s*'/g)].map((m) => m[1]) };
}
essai('GROUPES.master : Zones, Rémunération, Vue, Rôle', () => {
  const g = ecransDe('master');
  vrai(g.titre === 'Franchisés Master', 'titre : ' + g.titre);
  vrai(JSON.stringify(g.ecrans) === JSON.stringify(['masterZones', 'masterRemu', 'masterVue', 'masterRole']), 'écrans : ' + JSON.stringify(g.ecrans));
});
essai('GROUPES.completude : Jauges, Catégories, Recettes, Paramétrage', () => {
  const g = ecransDe('completude');
  vrai(g.titre === 'Complétude ERP', 'titre : ' + g.titre);
  vrai(JSON.stringify(g.ecrans) === JSON.stringify(['completude', 'catSections', 'verifRecettes', 'paramProduits']), 'écrans : ' + JSON.stringify(g.ecrans));
});

// Le rendu : le rail commun, la déclaration, les fichiers chargés.
essai('le rendu passe par Rail.html et pose le bouton Menu', () => {
  vrai(/Rail\.html\(/.test(tpl), 'Rail.html absent de templates.js');
  vrai(/Rail\.boutonMenu\(\)/.test(tpl), 'Rail.boutonMenu absent de templates.js');
  vrai(/<kbd class="rail__kbd">Ctrl K<\/kbd>/.test(tpl), 'indice Ctrl K absent');
});
essai('« Paramètres de l’assistant » joignable depuis l’Assistant de la marque', () => {
  const t = bloc(tpl, 'function tplAssistantMarque(c, x){');
  vrai(/x\.A\(c\.asm\.parametres\)/.test(t) && /Paramètres de l’assistant/.test(t), 'lien absent de tplAssistantMarque');
  vrai(/parametres: \(\) => this\.setState\(\{ screen: 'assistantParametres'/.test(app), 'le lien n’ouvre pas assistantParametres');
});
essai('la recherche trouve encore « Paramètres de l’assistant »', () => {
  const r = app.slice(app.indexOf('  valsRecherche('), app.indexOf("    ajoute('Écrans', coupe(ecrans));"));
  vrai(/\[\['assistantParametres', /.test(r), 'assistantParametres absent de la recherche');
});
essai('le cockpit déclare son rail', () => vrai(/Rail\.declarer\('pilotage'/.test(app), "Rail.declarer('pilotage', …) absent"));
essai('index.html charge rail.css et rail.js avant portails.js', () => {
  const css = index.indexOf('assets/css/rail.css'), js = index.indexOf('assets/js/rail.js'), p = index.indexOf('assets/js/portails.js');
  vrai(css > 0, 'rail.css non chargé');
  vrai(js > 0 && js < p, 'rail.js absent ou après portails.js');
});

if (echecs.length) {
  console.log('ÉCHEC - rail du Pilotage\n' + echecs.map((e) => '  - ' + e).join('\n'));
  process.exit(1);
}
console.log('OK — rail du Pilotage (' + n + ' essais)');
