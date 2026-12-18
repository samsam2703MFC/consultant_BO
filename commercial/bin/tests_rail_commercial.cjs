#!/usr/bin/env node
/*
 * Le rail commun dans le portail Commercial (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md,
 * annexe « Commercial » ; dessin : docs/maquettes/rail-unifie/apres.html?p=commercial). commercial.js est chargé tel quel
 * (sans document, il ne pose que window.CommercialRail) ; rail.js (celui du cockpit, que la page charge par son alias
 * /commercial/assets/) rend la définition, l'entrée allumée se lit dans le HTML. Sans dépendance.
 *
 *   node commercial/bin/tests_rail_commercial.cjs   (0 : tout passe ; 1 : la liste des échecs)
 */
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');

const racine = path.join(__dirname, '..', '..');
const dossier = path.join(racine, 'commercial/public/commercial');
const Rail = require(path.join(racine, 'shared/public/assets/js/rail.js'));

const echecs = [];
let n = 0;
function ok(nom, f) {
  try { f(); n++; } catch (e) { echecs.push(nom + ' — ' + (e && e.message)); }
}

let R = null;
ok('commercial.js se charge sans page et exporte le rail', () => {
  R = require(path.join(dossier, 'commercial.js'));
  assert.ok(R && Array.isArray(R.groupes), 'module.exports = CommercialRail');
});
R = R || { groupes: [] };
const items = () => R.groupes.reduce((t, g) => t.concat(g.items), []);
/** Les libellés allumés du rail quand la vue est `actif`. */
function allumes(def, actif) {
  const h = Rail.html(def, actif);
  return [...h.matchAll(/class="sidebar__item is-active"[^>]*>.*?<span class="sidebar__item-label">([^<]*)<\/span>/g)].map((m) => m[1]);
}

ok('portail', () => assert.strictEqual(R.portail, 'commercial'));
ok('groupes de l’annexe', () => {
  assert.deepStrictEqual(R.groupes.map((g) => g.titre), ['Terrain', 'Bureaux · webshop', 'Administration', 'Applications']);
});
ok('13 entrées, dans l’ordre de l’annexe', () => {
  assert.deepStrictEqual(items().map((i) => i.label), ['Ma semaine', 'Prospection', 'Suivi des offres', 'Mes gains',
    'Tableau de bord', 'Leads Meta', 'Bureaux et clients', 'Offres, bons et catalogues', 'Accords de remise', 'Échantillons',
    'Modèles d’e-mail', 'Paramètres', 'Suivi mobile']);
});
ok('ids = vues de la page', () => {
  assert.deepStrictEqual(items().map((i) => i.id), ['semaine', 'prospection', 'suivi', 'gains', 'tableau', 'leads', 'bureaux',
    'offres', 'accords', 'echantillons', 'modeles', 'reglages', 'mobile']);
});
ok('icônes de la maquette', () => {
  assert.deepStrictEqual(items().map((i) => i.ico), ['carte', 'adresse', 'perf', 'euro', 'board', 'mail', 'agences', 'offres',
    'euro', 'boite', 'mail', 'reglages', 'tablette']);
  for (const i of items()) { assert.ok(Object.prototype.hasOwnProperty.call(Rail.ICO, i.ico), i.ico + ' connue de rail.js'); }
});
ok('vues en #vue, même onglet', () => {
  for (const i of items().filter((x) => !x.ext)) { assert.strictEqual(i.href, '#' + i.id, i.label); }
});
ok('Suivi mobile : seule entrée ext, href mobile/, sans ↗ dans le libellé', () => {
  const ext = items().filter((i) => i.ext);
  assert.deepStrictEqual(ext.map((i) => i.id), ['mobile']);
  assert.strictEqual(ext[0].href, 'mobile/');
  for (const i of items()) { assert.ok(!/↗/.test(i.label), i.label); }
});
ok('action Nouveau bureau → #nouveau', () => {
  assert.deepStrictEqual(JSON.parse(JSON.stringify(R.action)), { label: 'Nouveau bureau', href: '#nouveau' });
});

ok('def() : compteurs en chiffres sur Leads, Bureaux, Accords', () => {
  const d = R.def({ leads: 5, bureaux: 2, accords: 1 });
  const h = Rail.html(d, 'semaine');
  const nb = [...h.matchAll(/<span class="sidebar__item-label">([^<]*)<\/span><span class="sidebar__count">(\d+)<\/span>/g)].map((m) => m[1] + '=' + m[2]);
  assert.deepStrictEqual(nb, ['Leads Meta=5', 'Bureaux et clients=2', 'Accords de remise=1']);
  assert.ok(!/class="count"/.test(h), 'plus de pastille .count');
  // La définition partagée n'est pas touchée.
  assert.ok(items().every((i) => i.n == null), 'RAIL sans compteur');
});
ok('def() : zéro ou inconnu, pas de compteur', () => {
  const h = Rail.html(R.def({ leads: 0, bureaux: null }), 'semaine');
  assert.ok(!/sidebar__count/.test(h));
});
ok('def() : compte et « Se déconnecter » vers la connexion du cockpit', () => {
  const d = R.def({}, { nom: 'Sam V', compte: { admin: true } }, 'https://h.be/consulant_bo/connexion/');
  assert.deepStrictEqual(JSON.parse(JSON.stringify(d.compte)), { nom: 'Sam V', role: 'Administrateur · siège' });
  assert.strictEqual(d.quitter.href, 'https://h.be/consulant_bo/connexion/?sortir=1');
  const s = R.def({}, { nom: 'Lea', compte: {} }, null);
  assert.strictEqual(s.compte.role, 'Siège');
  assert.ok(!s.quitter, 'sans adresse de connexion, pas de bouton');
  assert.ok(!R.def({}).compte, 'sans session lue, pas de compte');
});
ok('rien du rail d’avant : ni retour au cockpit, ni bloc Réseau, ni envoi des e-mails', () => {
  const h = Rail.html(R.def({ leads: 3 }, { nom: 'X' }, 'c/'), 'tableau');
  assert.ok(!/Retour au cockpit|Réseau ·|sidebar__brand|sidebar__account|Envoi des e-mails/.test(h));
});
ok('entrée allumée par vue', () => {
  const d = R.def({});
  assert.deepStrictEqual(allumes(d, 'tableau'), ['Tableau de bord']);
  assert.deepStrictEqual(allumes(d, 'reglages'), ['Paramètres']);
  assert.deepStrictEqual(allumes(d, 'prospection'), ['Prospection']);
  assert.deepStrictEqual(allumes(d, 'nouveau'), []);
});

/* --- La page : rail.js et rail.css par l'alias, plus de .count ni de règles du rail d'avant ------------------- */
const html = fs.readFileSync(path.join(dossier, 'index.html'), 'utf8');
const js = fs.readFileSync(path.join(dossier, 'commercial.js'), 'utf8');
const css = fs.readFileSync(path.join(dossier, 'commercial.css'), 'utf8');
ok('index.html charge rail.css et rail.js par l’alias /commercial/assets/', () => {
  assert.ok(/<link rel="stylesheet" href="assets\/css\/rail\.css">/.test(html), 'rail.css');
  assert.ok(/<script src="assets\/js\/rail\.js"><\/script>/.test(html), 'rail.js');
  assert.ok(html.indexOf('href="assets/css/rail.css"') > html.indexOf('href="commercial.css"'), 'rail.css après commercial.css');
  assert.ok(html.indexOf('src="assets/js/rail.js"') < html.indexOf('src="commercial.js"'), 'rail.js avant commercial.js');
});
ok('commercial.js : Rail.html, Rail.boutonMenu, Rail.vue sur api/cockpit, Rail.declarer', () => {
  assert.ok(/Rail\.html\(/.test(js));
  assert.ok(/Rail\.boutonMenu\(/.test(js));
  assert.ok(/Rail\.vue\('commercial', [^,]+, 'api\/cockpit'/.test(js));
  assert.ok(/Rail\.declarer\('commercial'/.test(js));
  assert.ok(!/class="count"/.test(js), 'plus de pastille .count');
});
ok('commercial.css : les règles du rail d’avant sont parties', () => {
  assert.ok(!/\.sidebar__item \.count|\.sidebar__brand|\.sidebar__account|\.sidebar__back|\.sidebar__kicker/.test(css));
});

if (echecs.length) {
  console.log('ÉCHECS (' + echecs.length + ') :\n- ' + echecs.join('\n- '));
  process.exit(1);
}
console.log('OK — ' + n + ' vérifications du rail du Commercial.');
