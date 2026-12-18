/* Les captures de la fiche A4 (écrans du Magasin démo, fausse API des vidéos : panel/tools/videos/mocks) :
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8101 -t <site> &
 *   node panel/docs/annonces/2026-12-18-ventes-et-marge/capturer.cjs && node panel/docs/annonces/2026-12-18-ventes-et-marge/rendre.cjs */
const path = require('path');
const { chromium } = require('playwright');
const { nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname;
(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server', '--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const p = await ctx.newPage();
  await p.addInitScript(() => document.addEventListener('DOMContentLoaded', () => { const s = document.createElement('style'); s.textContent = '.tu-annonce{display:none!important}'; document.head.appendChild(s); }));
  await p.goto('http://127.0.0.1:8101/dashboard/?shop=4&vue=rapports&rp=marge');
  await p.waitForTimeout(2500);
  await p.click('[data-act="racc"][data-du="2026-11-13"]'); await p.waitForTimeout(800);
  // 1. Le rail et les onglets
  await p.evaluate(() => { const r = document.querySelector('#db-rail .sidebar__item[data-vue=rapports]'); r.scrollIntoView({ block: 'center' }); });
  await p.waitForTimeout(300);
  const rr = await p.locator('#db-rail .sidebar__item[data-vue=rapports]').boundingBox();
  await p.screenshot({ path: path.join(OUT, 'g1-rail.png'), clip: { x: 0, y: Math.max(0, rr.y - 74), width: 246, height: 176 } });
  await p.screenshot({ path: path.join(OUT, 'g2-onglets.png'), clip: { x: 260, y: 80, width: 1170, height: 245 } });
  // 2. La liste des secteurs ouverte
  await p.click('[data-act="dd"][data-v="s"]'); await p.waitForTimeout(600);
  await p.click('[data-ch="s"][value="Boulangerie & Pâtisserie"]'); await p.waitForTimeout(600);
  const pop = await p.locator('.rpt-pop').boundingBox(), c0 = await p.locator('.rpt-choix').boundingBox();
  await p.screenshot({ path: path.join(OUT, 'g3-secteurs.png'), clip: { x: c0.x, y: c0.y, width: 620, height: pop.y + pop.height - c0.y + 10 } });
  await p.keyboard.press('Escape'); await p.waitForTimeout(500);
  // 3. Les cases et les fichiers
  await p.click('[data-champ="m-jour"]'); await p.waitForTimeout(500);
  await p.click('[data-champ="m-prix"]'); await p.waitForTimeout(500);
  const c = await p.locator('.rpt-choix').boundingBox();
  await p.screenshot({ path: path.join(OUT, 'g4-fichier.png'), clip: { x: c.x, y: c.y, width: c.width, height: c.height } });
  // 4. L'A4 en grand (le haut de la première page)
  const a = await ctx.newPage();
  await a.setViewportSize({ width: 794, height: 560 });
  await a.goto('file://' + path.resolve(__dirname, '../../../tools/videos/mocks/donnees/rapports-a4-jour.html'));
  await a.addStyleTag({ content: 'body{padding:26px 34px}' });
  await a.waitForTimeout(400);
  await a.screenshot({ path: path.join(OUT, 'g5-a4.png') });
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
