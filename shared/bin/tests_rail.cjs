#!/usr/bin/env node
/*
 * Le rail commun des portails (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md) :
 * shared/public/assets/js/rail.js chargé dans `vm` avec un window, un document, un localStorage et un fetch factices
 * qui enregistrent les appels. Sans dépendance.
 *
 *   node shared/bin/tests_rail.cjs   (0 : tout passe ; 1 : la liste des échecs)
 */
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const racine = path.join(__dirname, '..', '..');
const source = fs.readFileSync(path.join(racine, 'shared/public/assets/js/rail.js'), 'utf8');

/** Une classList factice (celle de <html>, des boutons). */
function classes() {
  const s = new Set();
  return {
    add: (c) => s.add(c), remove: (c) => s.delete(c), contains: (c) => s.has(c),
    toggle: (c, f) => { const on = f === undefined ? !s.has(c) : !!f; if (on) { s.add(c); } else { s.delete(c); } return on; },
  };
}

/** Un élément factice : `matches` dit à quels sélecteurs il répond (closest le cherche sur lui-même). */
function element(matches, attrs) {
  const a = Object.assign({}, attrs || {});
  const el = {
    focusé: 0,
    classList: classes(),
    getAttribute: (k) => (k in a ? a[k] : null),
    setAttribute: (k, v) => { a[k] = String(v); },
    focus: () => { el.focusé++; },
    closest: (sel) => (sel.split(',').some((x) => matches.includes(x.trim())) ? el : null),
  };
  return el;
}

/** Un monde neuf : rail.js chargé dans son propre contexte. */
function monde(opts) {
  const o = opts || {};
  const appels = [];
  const ecouteurs = {};
  const ecouteursFenetre = {};
  const stock = {};
  const html = { classList: classes() };
  const trouve = o.trouve || {};
  const document = {
    documentElement: html,
    addEventListener: (t, f) => { (ecouteurs[t] = ecouteurs[t] || []).push(f); },
    querySelector: (sel) => trouve[sel] || null,
    querySelectorAll: (sel) => (trouve[sel] ? [trouve[sel]] : []),
  };
  const ctx = {
    document,
    localStorage: o.sansStockage ? undefined : {
      getItem: (k) => (k in stock ? stock[k] : null),
      setItem: (k, v) => { stock[k] = String(v); },
      removeItem: (k) => { delete stock[k]; },
    },
    fetch: (url, init) => {
      appels.push({ url, init, corps: init && init.body ? JSON.parse(init.body) : null });
      return o.fetchRejette ? Promise.reject(new Error('réseau')) : Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true }) });
    },
    addEventListener: (t, f) => { (ecouteursFenetre[t] = ecouteursFenetre[t] || []).push(f); },
    innerWidth: 900,
    console, JSON, Promise, Date, Math, String, Array, Object, Error, setTimeout,
  };
  if (o.portails) { ctx.Portails = o.portails; }
  if (o.module) { ctx.module = { exports: {} }; }
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(source, ctx, { filename: 'rail.js' });
  return { Rail: ctx.Rail, ctx, appels, ecouteurs, ecouteursFenetre, stock, html };
}

const DEF = {
  portail: 'formation',
  groupes: [
    { titre: 'Formation', items: [
      { id: 'accueil', label: 'Accueil', ico: 'home', href: '#/accueil' },
      { id: 'continue', label: 'Formation continue', ico: 'cap', n: 3, ecrans: ['continue', 'continue-fiche'] },
      { id: 'postes', label: 'Postes <b>', ico: 'groupe', n: 0, attrs: 'data-h="7"' },
    ] },
    { titre: 'Documents', items: [
      { id: 'manuels', label: 'Catalogue des manuels', ico: 'livre', href: '/formation/catalogue/', ext: true },
    ] },
  ],
  compte: { nom: 'Sam Verhaegen', role: 'Administrateur · siège' },
  version: '1217',
  quitter: { href: '/connexion/sortir' },
};

const echecs = [];
let n = 0;
async function ok(nom, f) {
  try { await f(); n++; } catch (e) { echecs.push(nom + ' — ' + (e && e.message ? e.message : e)); }
}
const compte = (h, s) => h.split(s).length - 1;
const attendre = () => new Promise((r) => setTimeout(r, 0));

(async () => {
  const { Rail } = monde();

  await ok('Rail exposé', () => {
    assert.strictEqual(typeof Rail, 'object');
    for (const f of ['html', 'boutonMenu', 'ico', 'vue', 'declarer']) { assert.strictEqual(typeof Rail[f], 'function', f); }
    assert.strictEqual(typeof Rail.ICO, 'object');
  });

  await ok('module.exports quand module existe', () => {
    const m = monde({ module: true });
    assert.strictEqual(m.ctx.module.exports, m.Rail);
  });

  const h = Rail.html(DEF, 'accueil');

  await ok('nav du portail', () => {
    assert.ok(h.includes('<nav class="sidebar rail" data-rail="formation"'), h.slice(0, 120));
    assert.ok(h.includes('class="rail__haut"') && h.includes('class="sidebar__groups rail__groupes"') && h.includes('class="rail__bas"'));
  });
  await ok('deux groupes', () => assert.strictEqual(compte(h, 'sidebar__group-label'), 2));
  await ok('une seule entrée active, la bonne', () => {
    assert.strictEqual(compte(h, 'is-active'), 1);
    assert.strictEqual(compte(h, 'aria-current="page"'), 1);
    assert.ok(/<a class="sidebar__item is-active" aria-current="page" href="#\/accueil"/.test(h), 'entrée accueil active');
  });
  await ok('active par ses écrans', () => {
    const h2 = Rail.html(DEF, 'continue-fiche');
    assert.strictEqual(compte(h2, 'is-active'), 1);
    assert.ok(/class="sidebar__item is-active"[^>]*>[^]*?Formation continue/.test(h2));
    assert.ok(!/is-active[^>]*href="#\/accueil"/.test(h2));
  });
  await ok('compteur n > 0', () => assert.ok(h.includes('sidebar__count">3<')));
  await ok('compteur n = 0 absent', () => assert.strictEqual(compte(h, 'sidebar__count'), 1));
  await ok('lien externe', () => {
    assert.ok(/href="\/formation\/catalogue\/" target="_blank" rel="noopener"/.test(h));
    assert.ok(h.includes('class="rail__ext"'));
  });
  await ok('attrs tel quel', () => assert.ok(h.includes(' data-h="7"')));
  await ok('libellé échappé', () => {
    assert.ok(h.includes('Postes &lt;b&gt;'));
    assert.ok(!h.includes('Postes <b>'));
  });
  await ok('logo par défaut, logo donné', () => {
    assert.ok(h.includes('<img class="sidebar__logo" src="img/logo.png"'));
    assert.ok(Rail.html(Object.assign({}, DEF, { logo: '../assets/img/logo.png' }), '').includes('src="../assets/img/logo.png"'));
  });
  await ok('pied : compte, quitter, version', () => {
    assert.ok(h.includes('Sam Verhaegen') && h.includes('Administrateur · siège'));
    assert.ok(/class="rail__quitter"[^>]*data-rail="quitter"|data-rail="quitter"[^>]*class="rail__quitter"/.test(h));
    assert.ok(h.includes('aria-label="Se déconnecter"'));
    assert.ok(h.includes('Formation · v1217'));
    assert.ok(Rail.html(Object.assign({}, DEF, { version: '' }), '').includes('class="rail__version">Formation</span>'));
    assert.ok(!Rail.html(Object.assign({}, DEF, { quitter: undefined }), '').includes('data-rail="quitter"'), 'sans quitter, pas de bouton');
  });
  await ok('voile rendu', () => assert.ok(h.includes('<div class="rail-voile" data-rail="voile"></div>')));
  await ok('recherche et action', () => {
    const h3 = Rail.html(Object.assign({}, DEF, {
      recherche: '<div class="sidebar__search"><input type="search"></div>',
      action: { label: 'Nouveau <bureau>', href: '#/nouveau', attrs: 'data-x="1"' },
    }), '');
    assert.ok(h3.includes('<div class="sidebar__search"><input type="search"></div>'));
    assert.ok(/class="sidebar__action rail__action" href="#\/nouveau" data-x="1"/.test(h3));
    assert.ok(h3.includes('Nouveau &lt;bureau&gt;'));
  });
  await ok('entrée sans href : un bouton', () => assert.ok(/<button type="button" class="sidebar__item" data-h="7">/.test(h)));

  await ok('sans Portails : pas de sélecteur', () => assert.ok(!h.includes('portails')));
  await ok('avec Portails : son retour inclus', () => {
    const m = monde({ portails: { html: (c) => '<div class="portails" data-portails="' + c + '">SEL</div>' } });
    assert.ok(m.Rail.html(DEF, 'accueil').includes('<div class="portails" data-portails="formation">SEL</div>'));
  });

  await ok('icônes', () => {
    assert.ok(Rail.ico('board').includes('M3 3h7v7H3z'));
    for (const k of ['home', 'cap', 'video', 'livre', 'soleil', 'lune', 'aube', 'tablette', 'etoile', 'coche', 'dossier',
      'horloge', 'question', 'groupe', 'boucle', 'mail', 'euro', 'boite', 'carte', 'ext', 'etincelle', 'engrenage', 'photo',
      'grille', 'poubelle', 'maison', 'globe', 'signe', 'filtre', 'rapport', 'humeur', 'direct', 'quitter', 'plus', 'menu']) {
      assert.ok(typeof Rail.ICO[k] === 'string' && Rail.ICO[k].length > 4, 'icône ' + k);
    }
    const inconnue = Rail.ico('nexistepas');
    assert.ok(inconnue.includes('class="ico"'), 'repli neutre');
    assert.doesNotThrow(() => Rail.ico(undefined));
  });

  await ok('boutonMenu', () => {
    const b = Rail.boutonMenu();
    assert.ok(b.startsWith('<button type="button" class="rail-menu" data-rail="menu" aria-label="Menu" aria-expanded="false">'), b);
  });

  // Re-rendu pendant que le tiroir est ouvert (relecture finale, M-4) : le bouton dit l'état du tiroir, pas « fermé ».
  await ok('boutonMenu : aria-expanded suit le tiroir au re-rendu', () => {
    const m = monde();
    assert.ok(m.Rail.boutonMenu().includes('aria-expanded="false"'), 'fermé');
    m.html.classList.add('rail-ouvert');
    assert.ok(m.Rail.boutonMenu().includes('aria-expanded="true"'), 'ouvert : ' + m.Rail.boutonMenu());
    m.html.classList.remove('rail-ouvert');
    assert.ok(m.Rail.boutonMenu().includes('aria-expanded="false"'), 'refermé');
  });

  await ok('vue : une fois tant qu\'on reste sur l\'écran', async () => {
    const m = monde();
    m.Rail.vue('formation', 'accueil', '/api');
    m.Rail.vue('formation', 'accueil', '/api');
    assert.strictEqual(m.appels.length, 1);
    assert.strictEqual(m.appels[0].url, '/api/ecrans/vue');
    assert.strictEqual(m.appels[0].init.method, 'POST');
    assert.strictEqual(m.appels[0].init.keepalive, true);
    assert.strictEqual(m.appels[0].corps.ecran, 'formation-accueil');
    m.Rail.vue('formation', 'postes', '/api/');
    assert.strictEqual(m.appels[1].url, '/api/ecrans/vue');
    m.Rail.vue('formation', 'accueil', '/api', 'Sam');
    assert.strictEqual(m.appels.length, 3);
    assert.deepStrictEqual(m.appels[2].corps, { ecran: 'formation-accueil', qui: 'Sam' });
  });
  await ok('vue : Pilotage sans préfixe', () => {
    const m = monde();
    m.Rail.vue('pilotage', 'resultatJour', '/api');
    assert.strictEqual(m.appels[0].corps.ecran, 'resultatJour');
  });
  await ok('vue : fetch qui rejette, rien ne sort', async () => {
    const m = monde({ fetchRejette: true });
    assert.doesNotThrow(() => m.Rail.vue('formation', 'accueil', '/api'));
    await attendre();
  });
  await ok('vue : sans fetch, rien ne sort', () => {
    const m = monde();
    delete m.ctx.fetch;
    assert.doesNotThrow(() => m.Rail.vue('formation', 'accueil', '/api'));
  });

  await ok('declarer : une fois par jour, sans les ext', async () => {
    const m = monde();
    m.Rail.declarer('formation', DEF, '/api');
    m.Rail.declarer('formation', DEF, '/api');
    await attendre();
    assert.strictEqual(m.appels.length, 1);
    assert.strictEqual(m.appels[0].url, '/api/ecrans/rail');
    const c = m.appels[0].corps;
    assert.strictEqual(c.portail, 'formation');
    assert.deepStrictEqual(c.entrees.map((e) => e.id), ['accueil', 'continue', 'postes']);
    assert.deepStrictEqual(c.entrees[1], { id: 'continue', label: 'Formation continue', groupe: 'Formation', ecrans: ['continue', 'continue-fiche'] });
    assert.strictEqual(c.entrees[0].groupe, 'Formation');
    assert.ok(/^\d{4}-\d{2}-\d{2}$/.test(m.stock['rail-declare-formation']));
    m.Rail.declarer('ouvertures', DEF, '/api');
    assert.strictEqual(m.appels.length, 2, 'un autre portail déclare');
  });
  await ok('declarer : les écrans alias d\'une entrée partent avec elle (relecture finale, I-1)', () => {
    const m = monde();
    m.Rail.declarer('pilotage', { groupes: [{ titre: 'Produits', items: [
      { id: 'catalogue', label: 'Catalogue', ecrans: ['catalogue', 'anaprod'], alias: ['anaprod'] },
      { id: 'benchmark', label: 'Benchmark', alias: [] }] }] }, '/api');
    const e = m.appels[0].corps.entrees;
    assert.deepStrictEqual(e[0], { id: 'catalogue', label: 'Catalogue', groupe: 'Produits', ecrans: ['catalogue', 'anaprod'], alias: ['anaprod'] });
    assert.deepStrictEqual(e[1], { id: 'benchmark', label: 'Benchmark', groupe: 'Produits' });
  });
  await ok('declarer : déjà fait aujourd\'hui (stockage) → rien', () => {
    const m = monde();
    const d = new Date();
    const jour = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    m.stock['rail-declare-formation'] = jour;
    m.Rail.declarer('formation', DEF, '/api');
    assert.strictEqual(m.appels.length, 0);
    m.stock['rail-declare-formation'] = '2000-01-01';
    m.Rail.declarer('formation', DEF, '/api');
    assert.strictEqual(m.appels.length, 1);
  });
  await ok('declarer : échec avalé, le jour n\'est pas gardé', async () => {
    const m = monde({ fetchRejette: true });
    assert.doesNotThrow(() => m.Rail.declarer('formation', DEF, '/api'));
    await attendre(); await attendre();
    assert.strictEqual(m.stock['rail-declare-formation'], undefined);
  });
  await ok('declarer : sans localStorage, une fois par page', () => {
    const m = monde({ sansStockage: true });
    m.Rail.declarer('formation', DEF, '/api');
    m.Rail.declarer('formation', DEF, '/api');
    assert.strictEqual(m.appels.length, 1);
  });

  await ok('tiroir : menu ouvre, Échap ferme, focus rendu', () => {
    const actif = element(['.rail .sidebar__item.is-active']);
    const menu = element(['[data-rail="menu"]'], { 'aria-expanded': 'false' });
    const m = monde({ trouve: { '.rail .sidebar__item.is-active': actif, '[data-rail="menu"]': menu } });
    m.ecouteurs.click.forEach((f) => f({ target: menu, preventDefault() {} }));
    assert.ok(m.html.classList.contains('rail-ouvert'), 'ouvert');
    assert.strictEqual(menu.getAttribute('aria-expanded'), 'true');
    assert.strictEqual(actif.focusé, 1, 'focus sur l\'entrée active');
    m.ecouteurs.keydown.forEach((f) => f({ key: 'Escape', preventDefault() {} }));
    assert.ok(!m.html.classList.contains('rail-ouvert'), 'fermé par Échap');
    assert.strictEqual(menu.getAttribute('aria-expanded'), 'false');
    assert.strictEqual(menu.focusé, 1, 'focus rendu au bouton Menu');
  });
  await ok('tiroir : voile, entrée, largeur le ferment', () => {
    const menu = element(['[data-rail="menu"]']);
    const voile = element(['.rail-voile']);
    const entree = element(['.rail .sidebar__item', '.rail a', '.rail button']);
    const m = monde({ trouve: { '[data-rail="menu"]': menu } });
    const clic = (t) => m.ecouteurs.click.forEach((f) => f({ target: t, preventDefault() {} }));
    clic(menu); clic(voile);
    assert.ok(!m.html.classList.contains('rail-ouvert'), 'voile');
    clic(menu); clic(entree);
    assert.ok(!m.html.classList.contains('rail-ouvert'), 'entrée');
    clic(menu);
    m.ctx.innerWidth = 1280;
    m.ecouteursFenetre.resize.forEach((f) => f({}));
    assert.ok(!m.html.classList.contains('rail-ouvert'), 'largeur');
    clic(menu); clic(menu);
    assert.ok(!m.html.classList.contains('rail-ouvert'), 'menu bascule');
  });

  await ok('mode incorporé : ni rail, ni Menu, ni voile', () => {
    const css = fs.readFileSync(path.join(racine, 'shared/public/assets/css/rail.css'), 'utf8').replace(/\/\*[^]*?\*\//g, '');
    const regle = css.match(/([^{}]+)\{\s*display:\s*none;?\s*\}/g) || [];
    const sel = regle.map((r) => r.split('{')[0]).join(',').split(',').map((x) => x.trim());
    for (const s of ['.is-embedded .sidebar.rail', '.is-embedded .rail-menu', '.is-embedded .rail-voile', 'html.is-embedded.rail-ouvert .rail-voile']) {
      assert.ok(sel.includes(s), s + ' caché');
    }
  });

  if (echecs.length) { console.error('ÉCHEC\n - ' + echecs.join('\n - ')); process.exit(1); }
  console.log('OK — rail commun des portails (' + n + ' essais)');
})();
