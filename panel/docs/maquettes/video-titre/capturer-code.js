/* Le code (03/12/2026, variante B validée : « mettre une icône avec le commentaire au survol ») : l'icône de la vidéo
 * d'explication à côté du titre, son texte au survol, le lecteur au clic ; rien sur une page sans vidéo ni au téléphone.
 * Le site assemblé servi sur 127.0.0.1:8099 (panel/tools/videos/LISEZMOI.md), puis :
 *   node panel/docs/maquettes/video-titre/capturer-code.js */
const path = require('path');
const { chromium } = require('playwright');
const { nouveauContexte } = require('../../../tools/videos/mock');

const SORTIE = __dirname, BASE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099) + '/dashboard/?shop=4&vue=';

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const erreurs = [];
  const page = async (opts) => {
    const { ctx } = await nouveauContexte(b, opts);
    const p = await ctx.newPage();
    p.on('pageerror', e => erreurs.push(e.message));
    return p;
  };
  const p = await page({ viewport: { width: 1440, height: 900 }, dsf: 2 });
  const ouvrir = async (vue, attendre) => {
    await p.goto(BASE + vue);
    await p.waitForSelector(attendre || '.db-vt h1', { timeout: 30000 });
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    await p.waitForTimeout(1500);
    await p.evaluate(() => document.fonts.ready);
  };
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(SORTIE, nom + '.png') }); console.log('✓', nom); };
  const etat = () => p.evaluate(() => [...document.querySelectorAll('.db-tu-vid')].map(s => ({ vue: s.dataset.vue, id: (s.querySelector('.tu-titre') || {}).dataset?.id || null, tip: (s.querySelector('.tu-titre') || {}).dataset?.tip || null, visible: !!(s.offsetParent) })));

  await ouvrir('social'); console.log('social', JSON.stringify(await etat()));
  await p.hover('.db-vt .tu-titre'); await photo('code-1-reseaux-survol');
  await ouvrir('semaine'); console.log('semaine', JSON.stringify(await etat()));
  await p.hover('.db-vt .tu-titre'); await photo('code-2-semaine-survol');
  await ouvrir('tresorerie', '.tr-h1'); console.log('tresorerie', JSON.stringify(await etat()));
  await p.hover('.tr-hd .tu-titre').catch(() => console.log('tresorerie : pas d’icône'));
  await photo('code-3-tresorerie-survol');
  await ouvrir('tournees'); console.log('tournees', JSON.stringify(await etat()));
  await photo('code-4-tournees-sans-video');
  await ouvrir('social'); await p.click('.db-vt .tu-titre'); await p.waitForSelector('.tu-fen');
  await p.waitForTimeout(800); await p.evaluate(() => { const v = document.querySelector('.tu-video'); if (v) { v.pause(); } });
  console.log('lecteur', await p.$eval('.tu-fen h3', x => x.textContent));
  await photo('code-5-clic-lecteur');

  const t = await page({ viewport: { width: 390, height: 844 }, dsf: 2, ctx: { isMobile: true, hasTouch: true } });
  await t.goto(BASE + 'semaine'); await t.waitForTimeout(3000);
  console.log('téléphone', JSON.stringify(await t.evaluate(() => [...document.querySelectorAll('.db-tu-vid')].map(s => ({ vue: s.dataset.vue, visible: !!s.offsetParent })))));
  await t.screenshot({ path: path.join(SORTIE, 'code-6-telephone.png') }); console.log('✓ code-6-telephone');
  if (erreurs.length) { console.log('ERREURS JS', erreurs); }
  await b.close();
})();
