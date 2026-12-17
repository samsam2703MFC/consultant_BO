#!/usr/bin/env node
/*
 * Le menu du portail Ouvertures, défini une fois (formation/public/formation/ouvertures.js), et la règle qui dit à quel
 * portail appartient un écran de l'application de Formation (16/12/2026).
 *
 *   node formation/bin/tests_portail_ouvertures.cjs
 */
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');

const racine = path.join(__dirname, '..', '..');
const O = require(path.join(racine, 'formation/public/formation/ouvertures.js'));
let n = 0;
const ok = (nom, f) => { f(); n++; };

ok('compétence du franchisé → ouvertures', () => assert.strictEqual(O.portailDeRoute('rfcompetences', ['C-012'], 'formation'), 'ouvertures'));
ok('liste des compétences → ouvertures', () => assert.strictEqual(O.portailDeRoute('rfcompetences', [], 'formation'), 'ouvertures'));
ok('compétences produit → formation', () => assert.strictEqual(O.portailDeRoute('rfcompetences', ['produit'], 'ouvertures'), 'formation'));
ok('formation continue → formation', () => assert.strictEqual(O.portailDeRoute('rfformations', ['con'], 'ouvertures'), 'formation'));
ok('phase ouverture → ouvertures', () => assert.strictEqual(O.portailDeRoute('rfformations', ['ouv'], 'formation'), 'ouvertures'));
ok('phase pré-ouverture → ouvertures', () => assert.strictEqual(O.portailDeRoute('rfformations', ['pre', 'demarches'], 'formation'), 'ouvertures'));
ok('formations sans phase : reste', () => {
  assert.strictEqual(O.portailDeRoute('rfformations', [], 'formation'), 'formation');
  assert.strictEqual(O.portailDeRoute('rfformations', [], 'ouvertures'), 'ouvertures');
});
ok('examens, guide, pré-ouverture → ouvertures', () => {
  for (const e of ['rfexamens', 'rfform', 'rfpre']) { assert.strictEqual(O.portailDeRoute(e, [], 'formation'), 'ouvertures', e); }
});
ok('sopcomp, accueil → formation', () => {
  assert.strictEqual(O.portailDeRoute('sopcomp', [], 'ouvertures'), 'formation');
  assert.strictEqual(O.portailDeRoute('accueil', [], 'ouvertures'), 'formation');
});
ok('phases', () => {
  assert.deepStrictEqual(O.phasesDe('ouvertures'), ['pre', 'ouv']);
  assert.deepStrictEqual(O.phasesDe('formation'), ['con']);
});
ok('estOuvertures', () => {
  assert.strictEqual(O.estOuvertures('/ouvertures/formation/'), true);
  assert.strictEqual(O.estOuvertures('/ouvertures/'), true);
  assert.strictEqual(O.estOuvertures('/formation/'), false);
});

// Le menu et les écrans du Suivi franchisé (sf.js) : chaque vue du menu existe, chaque vue du rail est au menu.
const sf = fs.readFileSync(path.join(racine, 'formation/public/suivi-franchise/sf.js'), 'utf8');
const bloc = sf.slice(sf.indexOf('const ECRANS = {'), sf.indexOf('};', sf.indexOf('const ECRANS = {')));
const ecrans = [...bloc.matchAll(/^\s{4}(\w+): \[/gm)].map(m => m[1]);
assert.ok(ecrans.length >= 10, 'ECRANS lu dans sf.js');
const entrees = O.MENU.reduce((t, g) => t.concat(g.entrees), []);
const sfs = entrees.filter(e => e.sf).map(e => e.sf);
ok('chaque vue du menu est un écran', () => { for (const v of sfs) { assert.ok(ecrans.includes(v), v); } });
ok('chaque écran du rail est au menu', () => {
  for (const v of ecrans) { if (v !== 'dossier' && v !== 'application') { assert.ok(sfs.includes(v), v); } }
});
ok('ordre du menu', () => {
  assert.deepStrictEqual(O.MENU.map(g => g.titre), ['Ouvertures', 'Formation du franchisé', 'Après l’ouverture', '']);
  assert.deepStrictEqual(entrees.map(e => e.libelle), ['Dossiers en ouverture', 'Countdown et tâches', 'Agenda des ouvertures',
    'Candidats en formation', 'Formations', 'Guide et démarches', 'Compétences', 'Guide formations et compétences',
    'Examens théoriques', 'Banque de questions', 'Formateurs', 'Renouvellements', 'Équipes des magasins',
    'Réglages de l’application']);
});
ok('chaque entrée : sf ou fo', () => { for (const e of entrees) { assert.ok(!!e.sf !== !!e.fo, e.libelle); } });

// Les liens d'un écran de Formation vers la formation initiale mènent à une phase d'Ouvertures, jamais à « #/rfformations »
// seul (dans Formation, il ne montre que la formation continue).
ok('formation initiale : lien vers une phase', () => {
  const c = fs.readFileSync(path.join(racine, 'formation/public/formation/continue.js'), 'utf8');
  assert.ok(!/href="#\/rfformations"/.test(c), 'continue.js : #/rfformations sans phase');
});

// Les écrans du suivi vivent à /ouvertures/ : leurs liens vers les écrans pré-ouverture restent dans le portail
// (formation/#/…, à côté), jamais par l'adresse du portail Formation.
ok('suivi : liens vers formation/#/…', () => {
  const f = fs.readFileSync(path.join(racine, 'formation/public/suivi-franchise/ecr-formation.js'), 'utf8');
  const g = fs.readFileSync(path.join(racine, 'formation/public/suivi-franchise/ecr-guides.js'), 'utf8');
  assert.ok(!/portailFormation/.test(f + g), 'portailFormation encore lu');
  assert.ok(f.includes("href=\"formation/#/rfform\""), 'Compétences');
  assert.ok(g.includes("href=\"formation/#/rfexamens\""), 'Banque de questions');
});

console.log('OK — portail Ouvertures (' + n + ' vérifications)');
