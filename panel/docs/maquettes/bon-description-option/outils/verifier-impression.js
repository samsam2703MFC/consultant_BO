/* Contrôle du code (04/12/2026) : la page d’impression du Marketing (build de la branche, --base=/marketing/), le même bon
 * composé avec et sans `&desc=0` : 13 descriptions sur 2 feuilles, puis 0 sur 1. Lancer : node verifier-impression.js <build> */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path'), http = require('http');
const ICI = __dirname, MARKETING = process.argv[2], PORT = 8713, O = 'http://127.0.0.1:' + PORT;
const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' };
const srv = http.createServer((req, res) => {
  const u = decodeURIComponent(new URL(req.url, O).pathname); let f = u.startsWith('/marketing/') ? path.join(MARKETING, u) : null;
  if (f && fs.existsSync(f) && fs.statSync(f).isDirectory()) f = path.join(f, 'index.html');
  if (!f || !fs.existsSync(f)) { res.writeHead(404); return res.end(); }
  res.writeHead(200, { 'Content-Type': types[path.extname(f)] || 'application/octet-stream' }); fs.createReadStream(f).pipe(res);
});
(async () => {
  await new Promise(r => srv.listen(PORT, r));
  const b = await chromium.launch();
  for (const q of ['', '&desc=0']) {
    const p = await b.newPage();
    let appels = 0;
    await p.route('**/api/v1/public/marketing/catalogue-prints/**', r => { appels++; return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data: JSON.parse(fs.readFileSync(path.join(ICI, 'bon-fr.json'), 'utf8')), meta: {} }) }); });
    await p.goto(O + '/marketing/catalogue/?t=maquette&bon=fr&imprimer=0' + q);
    await p.waitForSelector('.bdc-sheet'); await p.waitForTimeout(800);
    console.log((q || 'sans paramètre') + ' : ' + await p.$$eval('.bdc-ds', n => n.length) + ' descriptions, ' + await p.$$eval('.bdc-sheet', n => n.length) + ' feuille(s), ' + appels + ' lecture(s)');
    await p.close();
  }
  await b.close(); srv.close();
})();
