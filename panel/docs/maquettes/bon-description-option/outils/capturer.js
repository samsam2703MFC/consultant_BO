/* Maquette « bon de commande : avec ou sans la description » (04/12/2026).
 * La VRAIE page Bon de commande du dashboard (panel/public/dashboard/bon.js : avant = le fichier d'aujourd'hui,
 * après = la même avec l'interrupteur « Description »), avec dans son cadre la VRAIE page d'impression du Marketing
 * (v1.30, en ligne). Réponses : celles que composer.php tire du vrai code du Marketing sur les réponses réelles de
 * TF Buddy pour Gosselies (produits.json, bon-fr.json, bon-fr-sans.json). Les avertissements dus à la simulation
 * (promotions non simulées, charte absente de la base de test) sont retirés de l'aperçu.
 * À côté de ce fichier : bon-avant.js (copie de panel/public/dashboard/bon.js) et bon-apres.js (la même, bon-apres.patch
 * appliqué), et les sorties de composer.php.
 * Lancer : node capturer.js <racine consultant_BO> <build du Marketing> <dossier de sortie> */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const http = require('http');
const ICI = __dirname;
const [RACINE, MARKETING, SORTIE] = [process.argv[2], process.argv[3], process.argv[4] || ICI];
const DASH = path.join(RACINE, 'panel/public/dashboard/');
const PORT = 8711, O = 'http://127.0.0.1:' + PORT;
const lire = f => JSON.parse(fs.readFileSync(path.join(ICI, f), 'utf8'));
const corps = lire('bon-corps.json');
const SIMULATION = ['PROMOTIONS_UNREADABLE', 'WEBSHOP_URL_UNKNOWN'];

function servir() {
  const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2', '.woff': 'font/woff', '.otf': 'font/otf', '.ttf': 'font/ttf', '.svg': 'image/svg+xml', '.webp': 'image/webp', '.jpg': 'image/jpeg' };
  return new Promise(ok => {
    const s = http.createServer((req, res) => {
      const u = decodeURIComponent(new URL(req.url, O).pathname);
      let f = null;
      if (u.startsWith('/marketing/')) { f = path.join(MARKETING, u); }
      else if (u.startsWith('/consultant_bo/assets/')) { f = path.join(RACINE, 'shared/public/assets', u.slice('/consultant_bo/assets/'.length)); }
      else if (u.startsWith('/consultant_bo/dashboard/') && u.endsWith('.css')) { f = path.join(DASH, path.basename(u)); }
      if (f && fs.existsSync(f) && fs.statSync(f).isDirectory()) { f = path.join(f, 'index.html'); }
      if (!f || !fs.existsSync(f)) { res.writeHead(404); return res.end(); }
      res.writeHead(200, { 'Content-Type': types[path.extname(f)] || 'application/octet-stream' });
      fs.createReadStream(f).pipe(res);
    }).listen(PORT, () => ok(s));
  });
}
const ok = data => ({ contentType: 'application/json', body: JSON.stringify({ success: true, data, meta: {} }) });

async function capturer(browser, script, nom, geste) {
  const p = await browser.newPage({ viewport: { width: 1440, height: 1250 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.route('**/api/cockpit/dashboard/catalogues**', r => {
    const u = new URL(r.request().url()), chemin = u.pathname.replace(/^.*\/catalogues/, ''), m = r.request().method();
    if (chemin === '/bon' && m === 'GET') return r.fulfill(ok({ shopId: 3, configured: true, title: 'Noël 2026', langs: ['fr'], products: corps.ids, updatedAt: '2026-12-04T15:00:00Z' }));
    if (chemin === '/conditions') return r.fulfill(ok({ shopId: 3, configured: true, ...corps.conditions, updatedAt: '2026-12-04T15:00:00Z' }));
    if (chemin === '/bon/produits') return r.fulfill(ok(lire('produits.json')));
    if (chemin === '/bon/impression') return r.fulfill(ok({ url: O + '/marketing/catalogue/?t=maquette' }));
    if (chemin === '/bon/apercu') {
      const b = JSON.parse(r.request().postData() || '{}'), lang = u.searchParams.get('lang') === 'nl' ? 'nl' : 'fr';
      const bon = lire(b.descriptions === false ? `bon-${lang}-sans.json` : `bon-${lang}.json`);
      bon.warnings = bon.warnings.filter(w => !SIMULATION.includes(w.code));
      return r.fulfill(ok(bon));
    }
    return r.fulfill({ status: 404, body: '{}' });
  });
  await p.route(O + '/consultant_bo/dashboard/', r => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
    + '<link rel="stylesheet" href="../assets/ds/global.css"><link rel="stylesheet" href="dashboard.css"><link rel="stylesheet" href="catalogue.css"><link rel="stylesheet" href="bon.css">'
    + '<style>body{margin:0}#m{padding:20px 24px;background:var(--color-background-tertiary,#F7F3EE)}</style></head><body><div id="m"></div></body></html>' }));
  await p.goto(O + '/consultant_bo/dashboard/');
  await p.addScriptTag({ content: fs.readFileSync(script, 'utf8') });
  await p.evaluate(() => document.getElementById('m').appendChild(window.DbBon.racine('3', 'Gosselies')));
  const cadre = async () => {
    const f = await (await p.waitForSelector('.bdcp-frame iframe')).contentFrame();
    await f.waitForSelector('.bdc-sheet', { timeout: 15000 });
    await f.evaluate(() => document.fonts.ready);
  };
  await cadre();
  if (geste) { await geste(p); }
  await p.waitForTimeout(2000);
  await cadre();
  const f = path.join(SORTIE, nom + '.png');
  await (await p.$('#m')).screenshot({ path: f });
  // Le haut de la page (la carte des produits et l'aperçu) : « Retrait et commande », dessous, ne change pas.
  const m = await (await p.$('#m')).boundingBox(), c = await (await p.$('.bdcp-card')).boundingBox(), a = await (await p.$('.bdcp-ap')).boundingBox();
  const haut = path.join(SORTIE, nom + '-haut.png');
  await p.screenshot({ path: haut, clip: { x: m.x, y: m.y, width: m.width, height: Math.max(c.y + c.height, a.y + a.height) - m.y + 20 } });
  await p.close();
  return f;
}

/** Le bon A4 en grand : la page d'impression du Marketing, le bon composé (avec ou sans la description) en réponse. */
async function feuille(browser, fichier, nom) {
  const p = await browser.newPage({ viewport: { width: 1100, height: 1500 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.route('**/api/v1/public/marketing/catalogue-prints/**', r => {
    const bon = lire(fichier);
    return r.fulfill(ok(bon));
  });
  await p.goto(O + '/marketing/catalogue/?t=maquette&bon=fr&imprimer=0');
  await p.waitForSelector('.bdc-sheet');
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(1200);
  const f = path.join(SORTIE, nom + '.png');
  await (await p.$('.bdc-sheet')).screenshot({ path: f });
  await p.close();
  return f;
}

(async () => {
  const s = await servir();
  const b = await chromium.launch();
  const faits = [];
  faits.push(await capturer(b, path.join(ICI, 'bon-avant.js'), 'avant'));
  faits.push(await capturer(b, path.join(ICI, 'bon-apres.js'), 'apres-avec'));
  faits.push(await capturer(b, path.join(ICI, 'bon-apres.js'), 'apres-sans', async p => { await p.click('[data-b="desc"]'); }));
  faits.push(await feuille(b, 'bon-fr.json', 'feuille-avec'));
  faits.push(await feuille(b, 'bon-fr-sans.json', 'feuille-sans'));
  await b.close(); s.close();
  console.log(faits.map(f => path.basename(f)).join('\n'));
})();
