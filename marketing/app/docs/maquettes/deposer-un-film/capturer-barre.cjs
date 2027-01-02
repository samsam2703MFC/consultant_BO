const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const UP = '/home/user/consultant_BO/marketing/app/public/uploads';
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.route('**/uploads/**', async (r) => {
    const f = path.join(UP, new URL(r.request().url()).pathname.replace(/^\/uploads\//, ''));
    if (!fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
    r.fulfill({ status: 200, contentType: TYPE[path.extname(f).toLowerCase()] || '', body: fs.readFileSync(f) });
  });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2200);
  await p.evaluate(() => {
    // « Déposer un film » à côté de « Importer des photos », qui reprend son vrai nom.
    const imp = [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Importer des photos');
    if (!imp) return;
    const film = imp.cloneNode(true);
    film.textContent = 'Déposer un film'; film.className = imp.className.replace(' btn--primary', ''); film.dataset.neuf = '1';
    imp.after(film);
    // La phrase sous la barre dit ce qu'on peut déposer.
    const ligne = [...document.querySelectorAll('p, div')].find((e) => e.textContent.trim().startsWith('9 fichiers ·'));
    if (ligne) { ligne.textContent = '9 fichiers · glissez des photos ou des vidéos n’importe où sur cet écran pour les déposer ; un film se morcelle par « Déposer un film ».'; ligne.dataset.neuf = '1'; }
    const css = document.createElement('style');
    css.textContent = '[data-neuf]{outline:2px solid #2E6E4E;outline-offset:3px;border-radius:9px}';
    document.head.append(css);
  });
  await p.waitForTimeout(400);
  await p.screenshot({ path: __dirname + '/8-apres-barre-mediatheque.png', clip: { x: 330, y: 120, width: 1270, height: 300 } });
  console.log('ok');
  await b.close();
})();
