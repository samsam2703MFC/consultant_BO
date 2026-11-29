/* Maquette « Bon de commande dans le rail » (29/11/2026). avant.png : l'écran du bon tel qu'il est en ligne (Mon catalogue ›
 * un catalogue › étape 5 › Ce que j'imprime › Le bon de commande), rendu par le vrai module avec des réponses simulées ;
 * l'aperçu de droite est la page d'impression du Marketing, remplacée ici par un cadre. apres.png : apres.html (statique).
 * Lancer : node panel/docs/maquettes/bon-de-commande/capturer.js */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const ICI = __dirname, RACINE = path.join(ICI, '../../../../'), DASH = path.join(RACINE, 'panel/public/dashboard/');
const O = 'http://185.180.206.46';
const cat = { id: 41, owner: 'boutique', title: 'Fêtes de fin d’année', status: 'imprime', printQty: 250, format: 'A5', langs: ['fr', 'nl'], pageCount: 16,
  source: { kind: 'gamme', ref: 2, label: 'Noël & Nouvel An' }, products: [], pages: [], offers: [], showAvailability: true };
const doc = { catalogue: { id: 41, title: cat.title, format: 'A5', owner: 'boutique' }, version: { shop: null, lang: 'fr' }, charter: { logoUrl: null, colors: { primary: '#8D1D2C', secondary: '#F3E6D8', accent: '#B0792A', ink: '#241C1A' } }, warnings: [],
  pages: [{ kind: 'cover', locked: true, title: cat.title, subtitle: '', eyebrow: 'Atelier by Max & Sandra - Gosselies', imageUrl: null, template: 'B', kicker: '2026', drawing: null, drawingUrl: null, noVisual: true }] };
const ok = data => ({ contentType: 'application/json', body: JSON.stringify({ success: true, data, meta: {} }) });
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  await p.route(O + '/consultant_bo/assets/**', r => { try { r.fulfill({ body: fs.readFileSync(path.join(RACINE, 'shared/public/assets', decodeURIComponent(new URL(r.request().url()).pathname.split('/').slice(3).join('/')))) }); } catch (e) { r.abort(); } });
  await p.route(O + '/consultant_bo/dashboard/*.css', r => r.fulfill({ contentType: 'text/css', body: fs.readFileSync(DASH + r.request().url().split('/').pop()) }));
  await p.route(O + '/marketing/catalogue/**', r => r.fulfill({ contentType: 'text/html', body: '<body style="margin:0;display:grid;place-items:center;height:100vh;background:#fff;font:13px system-ui;color:#9a948c;border:1px dashed #d8d0c4;box-sizing:border-box">aperçu A4 du bon (page d’impression du Marketing)</body>' }));
  await p.route('**/api/cockpit/dashboard/catalogues**', r => {
    const u = r.request().url().replace(/^.*catalogues/, ''), m = r.request().method();
    if (/^\/marque\?/.test(u)) return r.fulfill(ok([]));
    if (/^\/conditions/.test(u)) return r.fulfill(ok({ configured: false, minDelay: null, depositPct: null, holidayDeadlines: [], pickup: true, delivery: { enabled: false, radiusKm: null, feeCents: null }, note: { fr: '', nl: '' }, updatedAt: null }));
    if (/^\/41\/bon/.test(u)) return r.fulfill(ok({ counts: { products: 11, offers: 1, catalogueLeadHours: 48 } }));
    if (/^\/41\/impression/.test(u)) return r.fulfill(ok({ url: O + '/marketing/catalogue/?t=EXEMPLE' }));
    if (/^\/41\/document/.test(u)) return r.fulfill(ok(doc));
    if (/^\/41\/lien/.test(u)) return r.fulfill(ok(m === 'GET' ? [] : { url: O + '/marketing/c/EXEMPLE', qrUrl: null }));
    if (/^\/41\/verifications/.test(u)) return r.fulfill(ok({ items: [], seen: 0, total: 0 }));
    if (/^\/41/.test(u)) return r.fulfill(ok(cat));
    if (/^\/produits/.test(u)) return r.fulfill(ok({ products: [], categories: [], gammes: [], offers: [] }));
    return r.fulfill(ok(/^\?/.test(u) ? [cat] : []));
  });
  await p.route(O + '/consultant_bo/dashboard/', r => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
    + '<link rel="stylesheet" href="../assets/ds/global.css"><link rel="stylesheet" href="dashboard.css"><link rel="stylesheet" href="catalogue.css">'
    + '<style>body{margin:0}#m{padding:20px 24px;background:var(--color-background-tertiary,#F7F3EE)}</style></head><body><div id="m"></div></body></html>' }));
  await p.goto(O + '/consultant_bo/dashboard/');
  await p.addScriptTag({ content: fs.readFileSync(DASH + 'catalogue.js', 'utf8') });
  await p.evaluate(() => document.getElementById('m').appendChild(window.DbCatalogue.racine('3', 'Atelier by Max & Sandra - Gosselies')));
  await p.waitForTimeout(800);
  await p.click('tr.cl [data-cm="ouvrir"]');
  await p.waitForTimeout(1200);
  await p.click('[data-cm="quoi"][data-v="bon"]');
  await p.waitForTimeout(1500);
  await (await p.$('#m')).screenshot({ path: path.join(ICI, 'avant.png') });
  const q = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  await q.goto('file://' + path.join(ICI, 'apres.html'));
  await q.waitForTimeout(800);
  await q.screenshot({ path: path.join(ICI, 'apres.png'), fullPage: true });
  await b.close();
  console.log('avant.png et apres.png écrits');
})();
