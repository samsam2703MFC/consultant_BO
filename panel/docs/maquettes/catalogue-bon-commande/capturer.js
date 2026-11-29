/* Maquette « Bon de commande en PDF sur la carte d'un catalogue de la marque » (29/11/2026).
 * Rend le vrai module du dashboard (panel/public/dashboard/catalogue.js + .css) avec des réponses simulées du cockpit,
 * puis capture la carte telle qu'elle est (avant.png) et avec le bouton proposé (apres.png, ajouté dans la page de la
 * maquette seulement : rien n'est codé). Dessins et photos : DESSINS=<dossier des img/print/*.png>, PHOTOS=<dossier de
 * photos {id}.webp> (facultatifs ; sans eux, les cases restent vides).
 * Lancer : node panel/docs/maquettes/catalogue-bon-commande/capturer.js */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const ICI = __dirname, DASH = path.join(ICI, '../../../public/dashboard/');
const ORIGINE = 'http://185.180.206.46', M = ORIGINE + '/marketing/img/print/';
const lire = (dir, f) => { try { return dir ? fs.readFileSync(path.join(dir, f)) : null; } catch (e) { return null; } };
const P = (id, name, cents) => ({ kind: 'product', id, name, imageUrl: ORIGINE + '/photos/' + id + '.webp', priceCents: cents, currency: 'EUR', weightGrams: null, allergens: [] });
const doc = { catalogue: { id: 41, title: 'Fêtes de fin d’année', format: 'A5', owner: 'marque' }, version: { shop: null, lang: 'fr' },
  charter: { logoUrl: null, colors: { primary: '#8D1D2C', secondary: '#F3E6D8', accent: '#B0792A', ink: '#241C1A' } }, warnings: [], pages: [
    { kind: 'cover', locked: true, title: 'Fêtes de fin d’année', subtitle: '', eyebrow: 'Atelier by Max & Sandra - Gosselies', imageUrl: null, template: 'B', kicker: '2026', drawing: 'img/print/noel.png', drawingUrl: M + 'noel.png', noVisual: false },
    { kind: 'brand', locked: true, slot: 'page2', title: '' },
    { kind: 'products', locked: false, layout: 'grille', template: 'A', header: 'titre', category: 41000, gamme: 2, gammeTitle: 'Noël & Nouvel An', title: 'Cougnou', drawing: 'img/print/noel.png', drawingUrl: M + 'noel.png',
      products: [P(4100001, 'Cougnou - Sucre', 290), P(4100016, 'Cougnou - Sucre & Canelle', 290), P(4100003, 'Cougnou - Sucre & Chocolat', 290), P(4100002, 'Cougnou - Sucre & Raisin', 290), P(6700139, 'Cougnou Nature - 400 g.', 580), P(4100013, 'Galette Frangipane', 2490)] },
  ] };
const recu = { id: 41, owner: 'marque', title: 'Fêtes de fin d’année', status: 'pret', format: 'A5', langs: ['fr', 'nl'], pageCount: 16,
  source: { kind: 'gamme', ref: 14, refs: [14, 2, 9], label: 'Épiphanie + Saint-Nicolas + Noël & Nouvel An' }, products: [], pages: [],
  reception: { status: 'nouveau', receivedAt: '2026-11-29T06:00:00Z' }, print: { quantity: null } };

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 640 }, deviceScaleFactor: 2 });
  await p.route(ORIGINE + '/marketing/img/print/*.png', r => { const f = lire(process.env.DESSINS, r.request().url().split('/').pop()); return f ? r.fulfill({ contentType: 'image/png', body: f }) : r.abort(); });
  await p.route(ORIGINE + '/photos/*', r => { const f = lire(process.env.PHOTOS, r.request().url().split('/').pop()); return f ? r.fulfill({ contentType: 'image/webp', body: f }) : r.abort(); });
  await p.route('**/api/cockpit/dashboard/catalogues**', r => {
    const u = r.request().url();
    if (/\/marque\/41\/document/.test(u)) { return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data: doc, meta: {} }) }); }
    return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data: /\/marque\?/.test(u) ? [recu] : [], meta: {} }) });
  });
  // Les feuilles de style de la vraie page (design system, dashboard, catalogue), servies depuis le dépôt.
  const RACINE = path.join(ICI, '../../../../');
  const fichier = (rel, type) => r => { try { return r.fulfill({ contentType: type, body: fs.readFileSync(path.join(RACINE, rel, decodeURIComponent(new URL(r.request().url()).pathname.split('/').slice(3).join('/')))) }); } catch (e) { return r.abort(); } };
  await p.route(ORIGINE + '/consultant_bo/assets/**', fichier('shared/public/assets', undefined));
  await p.route(ORIGINE + '/consultant_bo/dashboard/*.css', r => r.fulfill({ contentType: 'text/css', body: fs.readFileSync(DASH + r.request().url().split('/').pop()) }));
  await p.route(ORIGINE + '/consultant_bo/dashboard/', r => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
    + '<link rel="stylesheet" href="../assets/ds/global.css"><link rel="stylesheet" href="dashboard.css"><link rel="stylesheet" href="catalogue.css">'
    + '<style>body{margin:0}#m{padding:20px 24px;background:var(--color-background-tertiary,#F7F3EE)}</style></head><body><div id="m"></div></body></html>' }));
  await p.goto(ORIGINE + '/consultant_bo/dashboard/');
  await p.addScriptTag({ content: fs.readFileSync(DASH + 'catalogue.js', 'utf8') });
  await p.evaluate(() => document.getElementById('m').appendChild(window.DbCatalogue.racine('3', 'Atelier by Max & Sandra - Gosselies')));
  await p.waitForTimeout(2500);
  const carte = async f => (await p.$('.cm-recu')).screenshot({ path: path.join(ICI, f) });
  await carte('avant.png');
  // Après (proposition) : « Bon de commande · PDF » au-dessus de « Le prendre tel quel » — le bon composé par le Marketing,
  // aux prix de MA boutique, dans les langues du catalogue.
  await p.evaluate(() => {
    const act = document.querySelector('.cm-recu__act');
    const btn = document.createElement('button');
    btn.className = 'cm-btn cm-recu__bon';
    btn.innerHTML = '<svg viewBox="0 0 16 16" width="13" height="13" aria-hidden="true" style="vertical-align:-2px;margin-right:6px"><path d="M8 2v8m0 0-3-3m3 3 3-3M3 13h10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>Bon de commande à mes prix · PDF';
    act.insertBefore(btn, act.firstChild);
  });
  await carte('apres.png');
  await b.close();
  console.log('avant.png et apres.png écrits dans ' + ICI);
})();
