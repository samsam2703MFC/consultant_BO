/* Maquette « description du webshop au catalogue et au bon de commande » (04/12/2026).
 * Rend la VRAIE page d'impression du Marketing (catalogue/index.html), construite deux fois : `srv-avant` (main) et
 * `srv-apres` (la branche), avec les mêmes réponses (doc-*.json, bon-*.json composés par le vrai code PHP sur les
 * réponses réelles de TF Buddy pour Gosselies). Photos : celles du webshop, téléchargées dans photos/.
 * Lancer : node capturer.js <dossier de sortie> */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const http = require('http');
const ICI = __dirname, SORTIE = process.argv[2] || ICI;

function servir(racine, port) {
  const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2', '.woff': 'font/woff', '.otf': 'font/otf', '.ttf': 'font/ttf', '.svg': 'image/svg+xml', '.webp': 'image/webp', '.jpg': 'image/jpeg' };
  return new Promise(ok => {
    const s = http.createServer((req, res) => {
      let f = path.join(racine, decodeURIComponent(new URL(req.url, 'http://x').pathname));
      if (fs.existsSync(f) && fs.statSync(f).isDirectory()) f = path.join(f, 'index.html');
      if (!fs.existsSync(f)) { res.writeHead(404); return res.end(); }
      res.writeHead(200, { 'Content-Type': types[path.extname(f)] || 'application/octet-stream' });
      fs.createReadStream(f).pipe(res);
    }).listen(port, () => ok(s));
  });
}

async function capturer(browser, port, quoi) {
  const p = await browser.newPage({ viewport: { width: 1100, height: 1400 }, deviceScaleFactor: 2 });
  await p.route('**/*.r2.dev/**', r => {
    const f = path.join(ICI, 'photos', r.request().url().split('/').pop());
    return fs.existsSync(f) ? r.fulfill({ contentType: 'image/webp', body: fs.readFileSync(f) }) : r.abort();
  });
  await p.route('**/api/v1/public/marketing/catalogue-prints/**', r => {
    const u = new URL(r.request().url());
    const lang = u.searchParams.get('lang') || 'fr';
    const f = u.pathname.endsWith('/order-form') ? `bon-${lang}.json` : `doc-${quoi.lang}.json`;
    return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data: JSON.parse(fs.readFileSync(path.join(ICI, f), 'utf8')), meta: {} }) });
  });
  const qs = quoi.bon ? `?t=maquette&bon=${quoi.lang}&imprimer=0` : `?t=maquette&lang=${quoi.lang}&imprimer=0`;
  await p.goto(`http://127.0.0.1:${port}/marketing/catalogue/${qs}`);
  await p.waitForSelector(quoi.bon ? '.bdc-sheet' : '.cat-sheet');
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(1500);
  const sheets = await p.$$(quoi.bon ? '.bdc-sheet' : '.cat-sheet');
  const files = [];
  for (const i of quoi.pages) {
    if (!sheets[i]) continue;
    const f = path.join(SORTIE, `${quoi.nom}-${i + 1}.png`);
    await sheets[i].screenshot({ path: f });
    files.push(f);
  }
  await p.close();
  return files;
}

(async () => {
  const sAvant = await servir(path.join(ICI, 'srv-avant'), 8701);
  const sApres = await servir(path.join(ICI, 'srv-apres'), 8702);
  const b = await chromium.launch();
  const faits = [];
  for (const [port, quand] of [[8701, 'avant'], [8702, 'apres']]) {
    faits.push(...await capturer(b, port, { nom: `${quand}-catalogue-fr`, lang: 'fr', pages: [0, 1, 2] }));
    faits.push(...await capturer(b, port, { nom: `${quand}-bon-fr`, lang: 'fr', bon: true, pages: [0, 1] }));
  }
  faits.push(...await capturer(b, 8702, { nom: 'apres-catalogue-nl', lang: 'nl', pages: [1] }));
  faits.push(...await capturer(b, 8702, { nom: 'apres-bon-nl', lang: 'nl', bon: true, pages: [0] }));
  await b.close(); sAvant.close(); sApres.close();
  console.log(faits.map(f => path.basename(f)).join('\n'));
})();
