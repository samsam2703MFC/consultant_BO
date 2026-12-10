/* Lot 2, Task 7 « Les photos à envoyer avant une visio » : captures RÉELLES de la page du franchisé (reel-page-franchise.png) et
 * du courriel d'annonce (reel-courriel.png), à comparer aux maquettes apres-page-franchise.png et apres-courriel.png (generer.js).
 * TOUT EST LOCAL : aucune requête ne quitte la machine. La page (consultant/public/suivi/) est ouverte à une adresse fictive
 * (http://cockpit.local/) dont chaque fichier est lu dans ce dépôt ; toute autre adresse est refusée. L'API est simulée, avec la
 * forme du contrat (GET /suivi/franchise) ; les photos à envoyer et le courriel sont ceux que rend le code (reel-franchise.php :
 * suPhotosAvantVisio, suRendre). Sont des EXEMPLES, comme sur la maquette : Magasin A, Consultant A, la visite du 16/12, les
 * deux photos reçues (pain, viennoiserie), le lien de visio.
 * Régénérer : node consultant/docs/maquettes/types-visite/lot2/reel-franchise.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const CODE = JSON.parse(execFileSync('php', [path.join(__dirname, 'reel-franchise.php')]).toString());
const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };
const PAGE = { magasin: { id: '1', court: 'Magasin A', nom: 'Magasin A' }, langue: 'fr', lu: '2026-12-10 10:00', aujourdhui: '2026-12-10',
  voit: { rapports: false, points: false, prochaine: true, msp: false, scoring: false, journalier: false, journal: false },
  prochaine: { id: 31, le: '2026-12-16', h: '09:30', duree: 90, type: 'Régulière', consultant: 'Consultant A', visio: 'https://meet.google.com/abc-defg-hij',
    photos: CODE.photos, photosAvant: '2026-12-15', sujets: ['Produit', 'Hygiène', 'Visuel', 'Planogramme', 'Assortiment', 'Mystery shopper'] } };
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 820, height: 1000 }, deviceScaleFactor: 2 });
  const appels = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url());
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) { appels.push(r.request().method() + ' ' + u.pathname); return r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(PAGE) }); }
    const f = fichier(decodeURIComponent(u.pathname.replace(/^\//, '')).replace(/\/$/, '/index.html'));
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + u.pathname }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  await p.goto('http://cockpit.local/suivi/?shop=1&jeton=essai', { waitUntil: 'load' });
  await p.waitForSelector('.fr-pv', { timeout: 15000 });
  await p.waitForTimeout(400);
  await p.screenshot({ path: OUT + 'reel-page-franchise.png', fullPage: true }); console.log('· reel-page-franchise.png');
  // Le courriel : le HTML que rend suRendre pour le modèle « annonce » (fr), dans le même cadre que la maquette.
  await p.setViewportSize({ width: 760, height: 900 });
  await p.setContent(`<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><style>body{margin:0;padding:24px;background:#F6F1EC;font:15px/1.5 system-ui,sans-serif;color:#1d1a17}
    .m{background:#fff;border:1px solid #e5ddd5;border-radius:12px;padding:20px 24px}.s{font-weight:700;margin:0 0 14px}</style></head><body><div class="m"><p class="s">${CODE.sujet}</p>${CODE.html}</div></body></html>`);
  await p.screenshot({ path: OUT + 'reel-courriel.png', fullPage: true }); console.log('· reel-courriel.png');
  console.log('appels /api/ (tous servis en local) :', appels.length); appels.forEach(a => console.log('  ', a));
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
