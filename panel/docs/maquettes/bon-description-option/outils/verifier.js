/* Contrôle du vrai bon.js (après) : l'interrupteur envoie descriptions à l'aperçu et à l'enregistrement ; un bon gardé « sans » s'ouvre éteint.
 * Lancer : node verifier.js <racine consultant_BO> <build du Marketing> <dossier de sortie> */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path'), http = require('http');
const ICI = __dirname, RACINE = process.argv[2], MARKETING = process.argv[3], SORTIE = process.argv[4];
const DASH = path.join(RACINE, 'panel/public/dashboard/'), PORT = 8712, O = 'http://127.0.0.1:' + PORT;
const lire = f => JSON.parse(fs.readFileSync(path.join(ICI, f), 'utf8'));
const corps = lire('bon-corps.json');
const ok = data => ({ contentType: 'application/json', body: JSON.stringify({ success: true, data, meta: {} }) });
const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2', '.woff': 'font/woff', '.otf': 'font/otf', '.ttf': 'font/ttf', '.svg': 'image/svg+xml', '.webp': 'image/webp', '.jpg': 'image/jpeg' };
const srv = http.createServer((req, res) => {
  const u = decodeURIComponent(new URL(req.url, O).pathname); let f = null;
  if (u.startsWith('/marketing/')) f = path.join(MARKETING, u);
  else if (u.startsWith('/consultant_bo/assets/')) f = path.join(RACINE, 'shared/public/assets', u.slice('/consultant_bo/assets/'.length));
  else if (u.startsWith('/consultant_bo/dashboard/') && u.endsWith('.css')) f = path.join(DASH, path.basename(u));
  if (f && fs.existsSync(f) && fs.statSync(f).isDirectory()) f = path.join(f, 'index.html');
  if (!f || !fs.existsSync(f)) { res.writeHead(404); return res.end(); }
  res.writeHead(200, { 'Content-Type': types[path.extname(f)] || 'application/octet-stream' }); fs.createReadStream(f).pipe(res);
});
async function page(b, garde, journal) {
  const p = await b.newPage({ viewport: { width: 1440, height: 1250 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.route('**/api/cockpit/dashboard/catalogues**', r => {
    const u = new URL(r.request().url()), c = u.pathname.replace(/^.*\/catalogues/, ''), m = r.request().method();
    if (c === '/bon' && m === 'GET') return r.fulfill(ok({ shopId: 3, configured: true, title: 'Noël 2026', langs: ['fr'], products: corps.ids, descriptions: garde, updatedAt: '2026-12-04T15:00:00Z' }));
    if (c === '/bon' && m === 'PUT') { const x = JSON.parse(r.request().postData()); journal.push(['PUT', x.descriptions]); return r.fulfill(ok({ shopId: 3, configured: true, ...x, updatedAt: '2026-12-04T17:00:00Z' })); }
    if (c === '/conditions') { if (m === 'PUT') { return r.fulfill(ok({ shopId: 3, configured: true, ...JSON.parse(r.request().postData()), updatedAt: '2026-12-04T17:00:00Z' })); } return r.fulfill(ok({ shopId: 3, configured: true, ...corps.conditions, updatedAt: '2026-12-04T15:00:00Z' })); }
    if (c === '/bon/produits') return r.fulfill(ok(lire('produits.json')));
    if (c === '/bon/impression') return r.fulfill(ok({ url: O + '/marketing/catalogue/?t=maquette' }));
    if (c === '/bon/apercu') {
      const x = JSON.parse(r.request().postData() || '{}'); journal.push(['apercu', x.descriptions]);
      const bon = lire(x.descriptions === false ? 'bon-fr-sans.json' : 'bon-fr.json');
      bon.warnings = bon.warnings.filter(w => !['PROMOTIONS_UNREADABLE', 'WEBSHOP_URL_UNKNOWN'].includes(w.code));
      return r.fulfill(ok(bon));
    }
    return r.fulfill({ status: 404, body: '{}' });
  });
  await p.route(O + '/consultant_bo/dashboard/', r => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
    + '<link rel="stylesheet" href="../assets/ds/global.css"><link rel="stylesheet" href="dashboard.css"><link rel="stylesheet" href="catalogue.css"><link rel="stylesheet" href="bon.css">'
    + '<style>body{margin:0}#m{padding:20px 24px;background:var(--color-background-tertiary,#F7F3EE)}</style></head><body><div id="m"></div></body></html>' }));
  await p.goto(O + '/consultant_bo/dashboard/');
  await p.addScriptTag({ content: fs.readFileSync(path.join(DASH, 'bon.js'), 'utf8') });
  await p.evaluate(() => document.getElementById('m').appendChild(window.DbBon.racine('3', 'Gosselies')));
  const f = await (await p.waitForSelector('.bdcp-frame iframe')).contentFrame();
  await f.waitForSelector('.bdc-sheet', { timeout: 15000 });
  return p;
}
const etat = p => p.$eval('[data-b="desc"]', e => e.getAttribute('aria-checked') + ' · ' + e.textContent.trim());
(async () => {
  await new Promise(r => srv.listen(PORT, r));
  const b = await chromium.launch(), J = [];
  const p = await page(b, undefined, J);
  console.log('ouvert (bon sans le champ) :', await etat(p), '· descriptions :', await (await (await p.$('.bdcp-frame iframe')).contentFrame()).$$eval('.bdc-ds', n => n.length));
  await p.click('[data-b="desc"]'); await p.waitForTimeout(1500);
  console.log('après clic :', await etat(p));
  const f = await (await p.$('.bdcp-frame iframe')).contentFrame();
  console.log('descriptions dans l’aperçu :', await f.$$eval('.bdc-ds', n => n.length));
  await (await p.$('.bdcp-card')).screenshot({ path: path.join(SORTIE, 'code-sans-carte.png') });
  await p.click('[data-b="enregistrer"]'); await p.waitForTimeout(800);
  console.log('journal :', JSON.stringify(J));
  await p.close();
  const p2 = await page(b, false, []);
  console.log('ouvert (bon gardé sans) :', await etat(p2));
  await p2.close();
  await b.close(); srv.close();
})();
