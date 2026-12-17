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
// [vue, entrée du rail qui la porte] (le 3e élément de chaque ligne d'ECRANS).
const ecransRail = [...bloc.matchAll(/^\s{4}(\w+): \['[^']*', '[^']*', '(\w+)'/gm)].map(m => [m[1], m[2]]);
const ecrans = ecransRail.map(x => x[0]);
assert.ok(ecrans.length >= 10, 'ECRANS lu dans sf.js');
const entrees = O.MENU.reduce((t, g) => t.concat(g.entrees), []);
const sfs = entrees.filter(e => e.sf).map(e => e.sf);
ok('chaque vue du menu est un écran', () => { for (const v of sfs) { assert.ok(ecrans.includes(v), v); } });
ok('chaque écran du rail est au menu', () => {
  for (const v of ecrans) { if (v !== 'dossier' && v !== 'application') { assert.ok(sfs.includes(v), v); } }
});
ok('ordre du menu (annexe de la spec du rail commun, 17/12/2026)', () => {
  assert.deepStrictEqual(O.MENU.map(g => g.titre), ['Ouvertures', 'Formation du franchisé', 'Examens', 'Après l’ouverture', 'Administration']);
  assert.deepStrictEqual(O.MENU.map(g => g.entrees.length), [3, 5, 4, 1, 1]);
  assert.deepStrictEqual(entrees.map(e => e.libelle), ['Dossiers en ouverture', 'Countdown et tâches', 'Agenda des ouvertures',
    'Candidats en formation', 'Formations', 'Guide et démarches', 'Compétences', 'Guide formations et compétences',
    'Examens théoriques', 'Banque de questions', 'Formateurs', 'Renouvellements', 'Équipes des magasins',
    'Réglages de l’application']);
});
ok('chaque entrée : sf ou fo', () => { for (const e of entrees) { assert.ok(!!e.sf !== !!e.fo, e.libelle); } });

// Le rail commun (rail.js) : une icône par entrée, celles de la maquette (docs/maquettes/rail-unifie/apres.html?p=ouvertures),
// connues du rail ; une clé par entrée, la même pour les deux faces du portail (« Usage des portails »).
const Rail = require(path.join(racine, 'formation/public/formation/rail.js'));
ok('icônes de la maquette, connues du rail', () => {
  assert.deepStrictEqual(entrees.map(e => e.ico), ['dossier', 'horloge', 'cal', 'cap', 'livre', 'form', 'coche', 'livre',
    'controle', 'question', 'crm', 'boucle', 'groupe', 'reglages']);
  for (const e of entrees) { assert.ok(Object.prototype.hasOwnProperty.call(Rail.ICO, e.ico), e.libelle + ' : ' + e.ico); }
});
ok('clés des entrées', () => {
  assert.deepStrictEqual(entrees.map(O.cle), ['dossiers', 'taches', 'agenda', 'formation', 'rfformations', 'rfformations_pre',
    'rfcompetences', 'rfform', 'examens', 'rfexamens', 'formateurs', 'renouvellements', 'equipes', 'reglages']);
  for (const e of entrees) { assert.ok(/^[A-Za-z0-9_-]+$/.test(O.cle(e)) && ('ouvertures-' + O.cle(e)).length <= 40, e.libelle); }
});
ok('les écrans du suivi rattachés à une entrée y restent allumés (et y sont déclarés)', () => {
  for (const e of entrees.filter(x => x.sf)) {
    const autres = ecransRail.filter(([v, r]) => r === e.sf && v !== e.sf).map(([v]) => v);
    assert.deepStrictEqual(e.allume || [], autres, e.libelle);
  }
});
ok('rail() : la définition de Rail.html, adresses de la face qui la demande', () => {
  const page = O.rail({ sf: '#', fo: 'formation/#/' });
  assert.deepStrictEqual(page.map(g => g.titre), O.MENU.map(g => g.titre));
  const its = page.reduce((t, g) => t.concat(g.items), []);
  assert.deepStrictEqual(its.map(i => i.id), entrees.map(O.cle));
  assert.deepStrictEqual(its.map(i => i.label), entrees.map(e => e.libelle));
  assert.deepStrictEqual(its.map(i => i.ico), entrees.map(e => e.ico));
  const par = Object.fromEntries(its.map(i => [i.id, i]));
  assert.strictEqual(par.dossiers.href, '#dossiers');
  assert.strictEqual(par.dossiers.vue, 'dossiers');
  assert.deepStrictEqual(par.dossiers.ecrans, ['dossier', 'application']);
  assert.strictEqual(par.rfformations_pre.href, 'formation/#/rfformations/pre/demarches');
  assert.strictEqual(par.rfformations_pre.vue, undefined);
  assert.deepStrictEqual(par.rfformations_pre.ecrans, ['rfpre']);
  assert.strictEqual(O.rail({ sf: '../#', fo: '#/' }).reduce((t, g) => t.concat(g.items), []).find(i => i.id === 'taches').href, '../#taches');
  // Rail.html : l'écran d'un dossier allume « Dossiers en ouverture » ; aucun groupe sans titre.
  const h = Rail.html({ portail: 'ouvertures', groupes: page }, 'dossier');
  assert.deepStrictEqual([...h.matchAll(/is-active"[^>]*>.*?sidebar__item-label">([^<]*)</g)].map(m => m[1]), ['Dossiers en ouverture']);
  assert.ok(!/sidebar__group-label"><\/div>/.test(h), 'un groupe sans titre');
});

// La page /ouvertures/ : le rail commun (rail.js, rail.css de Formation), le menu d'ouvertures.js, plus de lien vers le CRM
// au rail (la liste des portails y mène) ; sf.js rend Rail.html et compte par l'API du cockpit (celle de la garde).
ok('page : rail commun', () => {
  const p = fs.readFileSync(path.join(racine, 'formation/public/ouvertures/index.html'), 'utf8');
  assert.ok(p.includes('<link rel="stylesheet" href="formation/rail.css">'), 'rail.css');
  assert.ok(p.includes('<script src="formation/rail.js"></script>'), 'rail.js');
  assert.ok(p.indexOf('formation/rail.js') < p.indexOf('suivi-franchise/sf.js'), 'rail.js avant sf.js');
  assert.ok(!/CRM — recrutement/.test(p), 'lien CRM au rail');
  assert.ok(/FormationOuvertures\.rail\(\{ sf: '#', fo: 'formation\/#\/' \}\)/.test(p), 'groupes = FormationOuvertures.rail(…)');
  assert.ok(/data-api="api\/cockpit"/.test(p), 'garde : API du cockpit');
});
ok('sf.js : Rail.html, comptage et déclaration à l’API du cockpit', () => {
  assert.ok(/Rail\.html\(/.test(sf), 'Rail.html');
  assert.ok(/Rail\.vue\(PAGE\.portail, VUE, API_COCKPIT/.test(sf), 'Rail.vue(portail, VUE, API_COCKPIT…)');
  assert.ok(/Rail\.declarer\(PAGE\.portail, \{ groupes: PAGE\.groupes \}, API_COCKPIT\)/.test(sf), 'Rail.declarer');
  assert.ok(/Rail\.boutonMenu\(\)/.test(sf), 'bouton Menu');
  assert.ok(/ACCES_CONNEXION/.test(sf), 'Se déconnecter');
  assert.ok(!/sidebar__account|sf-rail-pied|sidebar__kicker/.test(sf), 'restes de l’ancien rail');
});

// Le kicker d'un écran du suivi = le groupe du rail qui le porte (relecture finale, M-6).
ok('sf.js : kickers des Examens et de l’Administration = leurs groupes du rail', () => {
  const groupeDe = (vue) => (O.MENU.find((g) => g.entrees.some((e) => e.sf === vue)) || {}).titre;
  for (const vue of ['examens', 'formateurs', 'renouvellements', 'reglages']) {
    const m = sf.match(new RegExp('\\n    ' + vue + ": \\['([^']+)'"));
    assert.ok(m, 'ECRANS.' + vue + ' absent');
    assert.strictEqual(m[1], groupeDe(vue), 'kicker de ' + vue);
  }
});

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
