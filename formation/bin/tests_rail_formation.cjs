#!/usr/bin/env node
/*
 * Le rail commun dans l'application de Formation (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md,
 * annexe « Formation » ; dessin : docs/maquettes/rail-unifie/apres.html?p=formation) : ses deux modes, /formation/ et
 * /ouvertures/formation/. portail.js est chargé dans `vm` avec un window et une adresse factices ; rail.js (copie de
 * Formation) rend la définition, l'entrée allumée se lit dans le HTML. Sans dépendance.
 *
 *   node formation/bin/tests_rail_formation.cjs   (0 : tout passe ; 1 : la liste des échecs)
 */
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const racine = path.join(__dirname, '..', '..');
const dossier = path.join(racine, 'formation/public/formation');
const O = require(path.join(dossier, 'ouvertures.js'));
const Rail = require(path.join(dossier, 'rail.js'));

/** FormationPortail tel que portail.js le pose, pour une page servie à `chemin`. */
function portail(chemin) {
  const ctx = {
    location: { pathname: chemin, href: 'https://h.be' + chemin, hash: '' },
    module: { exports: {} },
    console,
  };
  ctx.window = ctx;
  ctx.FormationOuvertures = O;
  ctx.FormationSop = { ecrans: {}, icones: {}, init() {}, apres() {} };
  vm.createContext(ctx);
  vm.runInContext(fs.readFileSync(path.join(dossier, 'portail.js'), 'utf8'), ctx, { filename: 'portail.js' });
  assert.ok(ctx.module.exports && ctx.module.exports.rail, 'portail.js exporte FormationPortail');
  return ctx.module.exports;
}

const echecs = [];
let n = 0;
function ok(nom, f) {
  try { f(); n++; } catch (e) { echecs.push(nom + ' — ' + (e && e.message)); }
}

/** Une valeur du contexte `vm` ramenée à celui du test (deepStrictEqual compare aussi les prototypes). */
const plat = (x) => (x == null ? x : JSON.parse(JSON.stringify(x)));
const items = (P) => P.rail.reduce((t, g) => t.concat(g.items), []);
/** Les libellés allumés du rail quand l'écran (clé) est `actif`. */
function allumes(P, actif) {
  const h = Rail.html({ portail: P.mode, groupes: P.rail }, actif);
  return [...h.matchAll(/class="sidebar__item is-active"[^>]*>.*?<span class="sidebar__item-label">([^<]*)<\/span>/g)].map((m) => m[1]);
}

/* --- Le mode Formation (/formation/) ----------------------------------------------------------------------------- */
const F = portail('/formation/');

ok('formation : mode', () => assert.strictEqual(F.mode, 'formation'));
ok('formation : groupes de l’annexe', () => {
  assert.deepStrictEqual(plat(F.rail.map((g) => g.titre)), ['Formation', 'SOP du magasin', 'Rédaction', 'Médiathèque', 'Documents']);
});
ok('formation : 15 entrées, dans l’ordre de l’annexe', () => {
  assert.deepStrictEqual(items(F).map((i) => i.label), ['Accueil', 'Formation continue', 'Postes', 'Données du panel',
    'Ouverture', 'Journée de travail', 'Fermeture', 'La tablette',
    'Rédaction des SOP', 'Compétences ↔ SOP', 'Compétences produit',
    'Gérer les vidéos', 'Toute la médiathèque', 'Catalogue des manuels', 'Dépliant des manuels']);
});
ok('formation : icônes de la maquette', () => {
  assert.deepStrictEqual(items(F).map((i) => i.ico), ['home', 'cap', 'groupe', 'rapport', 'aube', 'soleil', 'lune', 'tablette',
    'creer', 'etoile', 'coche', 'video', 'photo', 'livre', 'livre']);
});
ok('formation : aucune catégorie de vidéos', () => {
  for (const i of items(F)) { assert.ok(!/catalogue\/#\/videos\/c\//.test(i.href || ''), i.label); }
});
ok('formation : ids = clés d’écran', () => {
  assert.deepStrictEqual(items(F).filter((i) => !i.ext).map((i) => i.id), ['accueil', 'rfcontinue', 'rfmetiers', 'rfdonnees',
    'operationnel_ouverture', 'operationnel_journee', 'operationnel_fermeture', 'operationnel_tablette',
    'sopred', 'sopcomp', 'rfcompetences_produit', 'mediatheque']);
});
ok('formation : liens vers les autres pages (↗, sans id)', () => {
  const ext = items(F).filter((i) => i.ext);
  assert.deepStrictEqual(ext.map((i) => i.href), ['catalogue/#/videos', 'catalogue/', 'catalogue/depliant.html']);
  for (const i of ext) { assert.ok(!i.id, i.label); assert.ok(!/↗/.test(i.label), i.label); }
});
ok('formation : adresses des écrans', () => {
  const h = Object.fromEntries(items(F).filter((i) => !i.ext).map((i) => [i.id, i.href]));
  assert.strictEqual(h.operationnel_ouverture, '#/operationnel/ouverture');
  assert.strictEqual(h.rfcompetences_produit, '#/rfcompetences/produit');
  assert.strictEqual(h.accueil, '#/accueil');
});
ok('formation : clé d’écran (écran + _ + sous-adresse du rail)', () => {
  assert.strictEqual(F.cle('accueil', []), 'accueil');
  assert.strictEqual(F.cle('operationnel', ['ouverture']), 'operationnel_ouverture');
  assert.strictEqual(F.cle('operationnel', []), 'operationnel_journee');
  assert.strictEqual(F.cle('operationnel', ['fermeture', 'x']), 'operationnel_fermeture');
  assert.strictEqual(F.cle('rfcompetences', ['produit']), 'rfcompetences_produit');
  assert.strictEqual(F.cle('postes', ['12', '34']), 'postes');
  assert.strictEqual(F.cle('rfformations', ['con']), 'rfformations');
});
ok('formation : entrée allumée', () => {
  assert.deepStrictEqual(allumes(F, F.cle('accueil', [])), ['Accueil']);
  assert.deepStrictEqual(allumes(F, F.cle('operationnel', [])), ['Journée de travail']);
  assert.deepStrictEqual(allumes(F, F.cle('operationnel', ['tablette'])), ['La tablette']);
  assert.deepStrictEqual(allumes(F, F.cle('rfformations', ['con'])), ['Formation continue']);
  assert.deepStrictEqual(allumes(F, F.cle('postes', ['12'])), ['Données du panel']);
  assert.deepStrictEqual(allumes(F, F.cle('sop', ['3', 'editer'])), ['Rédaction des SOP']);
  assert.deepStrictEqual(allumes(F, F.cle('rfcompetences', ['produit'])), ['Compétences produit']);
});
ok('clés courtes et sûres', () => {
  for (const P of [F, portail('/ouvertures/formation/')]) {
    for (const i of items(P)) {
      for (const k of [i.id].concat(i.ecrans || [])) {
        if (!k) { continue; }
        assert.ok(/^[A-Za-z0-9_-]+$/.test(k) && (P.mode + '-' + k).length <= 40, k);
      }
    }
  }
});
ok('icônes connues du rail', () => {
  for (const P of [F, portail('/ouvertures/formation/')]) {
    for (const i of items(P)) { assert.ok(Object.prototype.hasOwnProperty.call(Rail.ICO, i.ico), i.label + ' : ' + i.ico); }
  }
});

/* --- Le mode Ouvertures (/ouvertures/formation/) : le menu d'ouvertures.js ------------------------------------------ */
const V = portail('/ouvertures/formation/');
const entrees = O.MENU.reduce((t, g) => t.concat(g.entrees), []);

ok('ouvertures : mode', () => assert.strictEqual(V.mode, 'ouvertures'));
ok('ouvertures : groupes = MENU', () => assert.deepStrictEqual(plat(V.rail.map((g) => g.titre)), O.MENU.map((g) => g.titre)));
ok('ouvertures : entrées = MENU', () => assert.deepStrictEqual(items(V).map((i) => i.label), entrees.map((e) => e.libelle)));
ok('ouvertures : vues du suivi à côté, dans le même onglet', () => {
  const vues = items(V).filter((i, k) => entrees[k].sf);
  for (const i of vues) { assert.strictEqual(i.ext, undefined, i.label); assert.ok(/^\.\.\/#\w+$/.test(i.href), i.href); }
  assert.deepStrictEqual(vues.map((i) => i.id), entrees.filter((e) => e.sf).map((e) => e.sf));
});
ok('ouvertures : écrans de Formation', () => {
  const fo = items(V).filter((i, k) => entrees[k].fo);
  assert.deepStrictEqual(fo.map((i) => i.id), entrees.filter((e) => e.fo).map((e) => e.fo + (e.sous ? '_' + e.sous.split('/')[0] : '')));
  const guide = fo.find((i) => i.id === 'rfformations_pre');
  assert.strictEqual(guide.href, '#/rfformations/pre/demarches');
  assert.deepStrictEqual(plat(guide.ecrans), ['rfpre']);
});
ok('ouvertures : clé et entrée allumée', () => {
  assert.strictEqual(V.cle('rfformations', ['pre', 'demarches']), 'rfformations_pre');
  assert.strictEqual(V.cle('rfformations', ['ouv']), 'rfformations');
  assert.strictEqual(V.cle('rfpre', []), 'rfpre');
  assert.deepStrictEqual(allumes(V, V.cle('rfformations', ['pre', 'demarches'])), ['Guide et démarches']);
  assert.deepStrictEqual(allumes(V, V.cle('rfformations', ['ouv'])), ['Formations']);
  assert.deepStrictEqual(allumes(V, V.cle('rfpre', [])), ['Guide et démarches']);
  assert.deepStrictEqual(allumes(V, V.cle('rfexamens', [])), ['Banque de questions']);
});
// Les deux faces d'Ouvertures (cette application et la page du suivi, /ouvertures/) partagent la déclaration du rail
// (rail.js : « rail-declare-ouvertures », une fois par jour pour les deux) : mêmes groupes, mêmes clés, mêmes écrans.
ok('ouvertures : même rail déclaré que la page du suivi', () => {
  const decl = (gs) => plat(gs).map((g) => ({ titre: g.titre, items: g.items.map((i) => ({ id: i.id, label: i.label, ico: i.ico, ecrans: i.ecrans || [] })) }));
  assert.ok(typeof O.rail === 'function', 'FormationOuvertures.rail');
  assert.deepStrictEqual(decl(V.rail), decl(O.rail({ sf: '#', fo: 'formation/#/' })));
});

/* --- Le compte du pied ------------------------------------------------------------------------------------------- */
ok('compte : administrateur, siège, inconnu', () => {
  assert.deepStrictEqual(plat(F.compte({ nom: 'Sam', compte: { nom: 'Sam', admin: true } })), { nom: 'Sam', role: 'Administrateur · siège' });
  assert.deepStrictEqual(plat(F.compte({ nom: 'Léa', compte: { nom: 'Léa', admin: false } })), { nom: 'Léa', role: 'Siège' });
  assert.deepStrictEqual(plat(F.compte({ nom: 'Siège', compte: null })), { nom: 'Siège', role: 'Siège' });
  assert.strictEqual(F.compte(null), null);
});

/* --- Le branchement : la page, formation.js, la feuille ------------------------------------------------------------- */
const lire = (f) => fs.readFileSync(path.join(dossier, f), 'utf8');
ok('page : rail.css et rail.js chargés', () => {
  const p = lire('index.html');
  assert.ok(p.includes('href="rail.css"'), 'rail.css');
  const r = p.indexOf('src="rail.js"');
  assert.ok(r > 0 && r < p.indexOf('src="formation.js"'), 'rail.js avant formation.js');
  assert.ok(p.indexOf('href="rail.css"') > p.indexOf('href="formation.css"'), 'rail.css après formation.css');
});
ok('formation.js : le rail commun, ses compteurs, son bouton Menu', () => {
  const j = lire('formation.js');
  for (const s of ['Rail.html(', 'Rail.vue(', 'Rail.declarer(', 'Rail.boutonMenu(', 'ACCES_CONNEXION', '?sortir=1']) { assert.ok(j.includes(s), s); }
  assert.ok(!/fm-burger|fm-veil|S\.menu/.test(j), 'le tiroir propre est parti');
});
ok('formation.css : plus de tiroir propre', () => assert.ok(!/fm-burger|fm-veil|is-menu/.test(lire('formation.css'))));
ok('garde.js : l’adresse de la connexion exposée', () => assert.ok(/window\.ACCES_CONNEXION = cockpit\(j, 'connexion\/'\)/.test(lire('garde.js'))));

if (echecs.length) {
  console.log(echecs.map((e) => 'ÉCHEC - ' + e).join('\n'));
  console.log(n + ' réussi(s), ' + echecs.length + ' échec(s)');
  process.exit(1);
}
console.log('OK - ' + n + ' essais du rail de la Formation');
