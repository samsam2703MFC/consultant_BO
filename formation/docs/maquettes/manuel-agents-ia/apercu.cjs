// Aperçu local du manuel « L'équipe IA » : le vrai catalogue, servi depuis le site assemblé ; seule l'API est remplacée
// par le manuel assemblé depuis le code (doc.json). node apercu.cjs <site> <doc.json> <sortie> [fr|nl]
const { chromium } = require('playwright');
const http = require('http'), fs = require('fs'), path = require('path');
const [site, docF, out, langue = 'fr'] = process.argv.slice(2);
const TYPES = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.otf': 'font/otf', '.json': 'application/json', '.jpg': 'image/jpeg', '.woff2': 'font/woff2', '.ttf': 'font/ttf' };
const srv = http.createServer((q, r) => {
  let u = decodeURIComponent(q.url.split('?')[0]);
  if (u.includes('/api/cockpit/')) {
    const j = u.endsWith('/formation/equipe-ia') ? fs.readFileSync(docF) : u.endsWith('/formation/sop/liste') ? '{"sops":[]}' : u.endsWith('/formation/ref') ? '{"domaines":[]}' : u.endsWith('/acces/moi') ? '{"connecte":true,"role":"siege","nom":"Aperçu","mode":"ouvert"}' : '{}';
    r.writeHead(200, { 'Content-Type': 'application/json' }); return r.end(j);
  }
  let f = path.join(site, u); if (u.endsWith('/')) f = path.join(f, 'index.html');
  fs.readFile(f, (e, d) => { if (e) { r.writeHead(404); return r.end(); } r.writeHead(200, { 'Content-Type': TYPES[path.extname(f)] || 'application/octet-stream' }); r.end(d); });
}).listen(0, async () => {
  const port = srv.address().port, base = `http://127.0.0.1:${port}/formation/catalogue/`;
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 1000 }, deviceScaleFactor: 1 });
  await ctx.addInitScript(l => { try { localStorage.setItem('ctLangue', l); } catch (e) {} }, langue);
  await ctx.addInitScript(() => { window.print = () => {}; });
  const p = await ctx.newPage();
  const rates = []; p.on('requestfailed', q => rates.push(q.url())); p.on('response', q => { if (q.status() >= 400) rates.push(q.status() + ' ' + q.url()); });
  p.on('pageerror', e => console.log('ERREUR PAGE', e.message));
  await p.goto(base + '#/', { waitUntil: 'networkidle' });
  await p.waitForTimeout(600);
  fs.mkdirSync(out, { recursive: true });
  await p.screenshot({ path: path.join(out, `grille-${langue}.png`), fullPage: true });
  await p.goto(base + '#/m/equipe-ia/imprimer', { waitUntil: 'networkidle' });

  await p.waitForSelector('.pg', { state: 'attached', timeout: 20000 }).catch(async () => console.log('aucune page', (await p.evaluate(() => document.getElementById('ct').innerText)).slice(0, 300)));
  await p.waitForTimeout(1500);
  // toutes les pages, à plat, telles qu'elles s'impriment
  const info = await p.evaluate(() => {
    const z = document.getElementById('ct-imprime') || document.body;
    const pages = [...z.querySelectorAll('.pg')];
    return { n: pages.length, zone: z.id, restes: pages.map((pg, i) => { const c = pg.querySelector('.pg-corps'); if (!c) return null; const der = c.lastElementChild; const bas = der ? der.getBoundingClientRect().bottom - c.getBoundingClientRect().top : 0; return { page: i + 1, reste: Math.round(c.clientHeight - bas), deborde: c.scrollHeight > c.clientHeight + 1 }; }).filter(Boolean) };
  });
  console.log(JSON.stringify(info));
  console.log('ratés :', [...new Set(rates)].slice(0, 12));
  await p.evaluate(() => {
    const z = document.getElementById('ct-imprime'); if (!z) return;
    document.body.innerHTML = ''; document.body.appendChild(z);
    z.style.cssText = 'display:grid;grid-template-columns:repeat(4,148mm);gap:6mm;padding:6mm;background:#faf7f2;position:static;visibility:visible';
    z.querySelectorAll('.pg').forEach(x => { x.style.border = '1px solid #e6e0d8'; });
  });
  await p.waitForTimeout(800);
  const boites = await p.evaluate(() => [...document.querySelectorAll('#ct-imprime .pg')].map(x => { const r = x.getBoundingClientRect(); return { x: r.left + scrollX, y: r.top + scrollY, w: r.width, h: r.height }; }));
  const restes = await p.evaluate(() => [...document.querySelectorAll('#ct-imprime .pg')].map((pg, i) => { const c = pg.querySelector('.pg-corps'); if (!c) return null; const d = c.lastElementChild; return { page: i + 1, reste: Math.round(c.getBoundingClientRect().bottom - (d ? d.getBoundingClientRect().bottom : 0)), deborde: c.scrollHeight > c.clientHeight + 1 }; }).filter(Boolean));
  console.log('restes', JSON.stringify(restes.map(r => r.page + ':' + r.reste + (r.deborde ? '!' : ''))));
  for (let i = 0; i < boites.length; i += 4) {
    const g = boites.slice(i, i + 4), x = g[0].x - 8, y = g[0].y - 8;
    await p.screenshot({ path: path.join(out, `planche-${langue}-${String(i / 4 + 1).padStart(2, '0')}.png`), fullPage: true, clip: { x, y, width: g[g.length - 1].x + g[g.length - 1].w - x + 8, height: g[0].h + 16 } });
  }
  await b.close(); srv.close();
});
