// L'éditeur d'un service avec deux lignes (horaire coupé) : la capture « avant » et la maquette « après ».
// node capturer.cjs  — le site assemblé tourne sur 127.0.0.1:8099 (shared/bin/assembler_public.php, php -S), la fausse
// API des vidéos répond (panel/tools/videos/mock.js : « Magasin démo », prénoms inventés, jeudi 19/11/2026).
// Le cas : Emma Garnier (vente), au repos le vendredi 20 ; 07:00–11:00, puis 15:00–18:30.
// Les chiffres de l'« après » sont ceux du module : l'état de départ lu à l'ouverture (aucun service), l'état d'arrivée lu
// après avoir réellement ajouté le premier bloc dans la fausse API et tiré le second. Seul le dessin des deux lignes
// (apres.js, apres.css) est posé par-dessus.
const { chromium } = require('playwright'); const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const EMP = 205, JOUR = '2026-11-20', B1 = [7 * 60, 11 * 60], B2 = [15 * 60, 18 * 60 + 30];
(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 1000 }, dsf: 2 });
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto('http://127.0.0.1:8099/dashboard/?shop=' + DEMO.shop + '&vue=equipe');
  await p.waitForSelector('[data-eqp-onglet="planning"]', { timeout: 30000 }); await p.click('[data-eqp-onglet="planning"]');
  await p.waitForSelector('[data-eqp-cell]', { timeout: 20000 }); await p.waitForTimeout(1200);
  const tard = p.getByText('Plus tard', { exact: true }); if (await tard.count()) { await tard.first().click(); await p.waitForTimeout(300); }
  const ouvrir = async () => { await p.click(`[data-eqp-cell="${JOUR}"][data-emp="${EMP}"]`, { position: { x: 6, y: 6 } }); await p.waitForSelector('.eqp-fo [data-eqp-trace]'); await p.waitForTimeout(300); };
  const tirer = async ([de, a]) => {
    const g = await p.evaluate(() => { const t = document.querySelector('[data-eqp-trace]'), r = t.getBoundingClientRect(); return { x: r.left, y: r.top, w: r.width, h: r.height, h0: +t.dataset.h0, h1: +t.dataset.h1 }; });
    const X = m => g.x + (m - g.h0) / (g.h1 - g.h0) * g.w, y = g.y + g.h - 6;
    await p.mouse.move(X(de), y); await p.mouse.down(); await p.mouse.move(X((de + a) / 2), y, { steps: 6 }); await p.mouse.move(X(a), y, { steps: 6 }); await p.mouse.up(); await p.waitForTimeout(300);
  };
  const lireEffets = () => p.evaluate(() => ({
    effs: [...document.querySelectorAll('.eqp-fo-effs > div')].map(d => ({ b: d.querySelector('b') ? d.querySelector('b').innerHTML : '', em: d.querySelector('em') ? d.querySelector('em').textContent : '' })),
    prix: document.querySelector('.eqp-fo-carte.on .prix').textContent, nav: document.querySelector('.eqp-fo-nav').innerHTML, jour: document.querySelector('.eqp-fo-carte.on .d').innerHTML }));
  // Avant : une seule ligne ; en tirer une deuxième remplace la première.
  await ouvrir(); await tirer(B1);
  const A = await lireEffets();
  await p.locator('.eqp-fo').screenshot({ path: path.join(__dirname, 'avant.png') });
  // L'état d'arrivée, calculé par le module : le premier bloc ajouté (fausse API), le second tiré.
  await p.click('[data-eqp-ok]'); await p.waitForSelector('.eqp-fo', { state: 'detached' }); await p.waitForTimeout(1500);
  await ouvrir(); await tirer(B2);
  const Z = await lireEffets();
  await p.addStyleTag({ path: path.join(__dirname, 'apres.css') });
  await p.addScriptTag({ path: path.join(__dirname, 'apres.js') });
  await p.evaluate(([A, Z, B1, B2]) => window.EQ2.poser(A, Z, B1, B2), [A, Z, B1, B2]); await p.waitForTimeout(300);
  await p.locator('.eqp-fo').screenshot({ path: path.join(__dirname, 'apres.png') });
  fs.writeFileSync(path.join(__dirname, 'chiffres.json'), JSON.stringify({ avant: Object.assign({}, A, { nav: undefined }), arrivee: Object.assign({}, Z, { nav: undefined }) }, null, 1));
  // La planche : avant et après côte à côte.
  const pl = await ctx.newPage(); await pl.setViewportSize({ width: 2000, height: 900 });
  await pl.goto('file://' + path.join(__dirname, 'planche.html')); await pl.waitForTimeout(500);
  await pl.locator('main').screenshot({ path: path.join(__dirname, 'planche.png') });
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'sans erreur de page'); 
  await b.close();
})();
