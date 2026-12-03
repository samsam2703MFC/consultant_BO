/* Maquette (03/12/2026) : l'icône de la vidéo d'explication en rouge, « comme YouTube » (Sam). Avant : l'icône codée
 * (le carré neutre). Après : un rectangle rouge aux coins arrondis, le triangle de lecture blanc, plein.
 *   R1 : le rouge de YouTube (#FF0000) ;  R2 : le Ruby de la marque (#8D1D2C).
 * Le site assemblé servi sur 127.0.0.1:8099 (panel/tools/videos/LISEZMOI.md), puis :
 *   node panel/docs/maquettes/video-titre/capturer-rouge.js */
const path = require('path');
const fs = require('fs');
const { chromium } = require('playwright');
const { nouveauContexte } = require('../../../tools/videos/mock');

const SORTIE = __dirname, BASE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099) + '/dashboard/?shop=4&vue=';
const TRIANGLE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.5 5.8v12.4L19 12z" fill="currentColor"/></svg>';
const CSS = c => `
.tu-annonce{display:none!important}
.tu-titre{width:30px;height:21px;border:0;border-radius:6px;background:${c};color:#fff}
.tu-titre:hover{background:${c};color:#fff;filter:brightness(.88)}
.tu-titre svg{width:12px;height:12px}`;

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const p = await ctx.newPage();
  const ouvrir = async (vue, css) => {
    await p.goto(BASE + vue);
    await p.waitForSelector('.db-vt .tu-titre', { timeout: 30000 });
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' + (css || '') });
    if (css) { await p.evaluate(t => document.querySelectorAll('.tu-titre').forEach(x => { x.innerHTML = t; }), TRIANGLE); }
    await p.waitForTimeout(1200);
    await p.evaluate(() => document.fonts.ready);
  };
  const photo = async (nom, survol) => {
    if (survol) { await p.hover('.db-vt .tu-titre'); } else { await p.mouse.move(900, 600); }
    await p.waitForTimeout(300); await p.screenshot({ path: path.join(SORTIE, nom + '.png') }); console.log('✓', nom);
  };
  await ouvrir('social'); await photo('6-rouge-avant'); await photo('6-rouge-avant-survol', true);
  await ouvrir('social', CSS('#FF0000')); await photo('7-rouge-r1-youtube'); await photo('7-rouge-r1-youtube-survol', true);
  await ouvrir('social', CSS('#8D1D2C')); await photo('8-rouge-r2-ruby'); await photo('8-rouge-r2-ruby-survol', true);

  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(SORTIE, n + '.png')).toString('base64');
  const bande = (n, t) => `<figure><figcaption>${t}</figcaption><div class="c" style="background-image:url(${img(n)})"></div></figure>`;
  const q = await ctx.newPage();
  await q.setViewportSize({ width: 1200, height: 600 });
  await q.setContent(`<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 28px;background:#fff;font:400 14px 'Gotham',system-ui,sans-serif;color:#1c1a17}
    h1{font-size:18px;font-weight:400;margin:0 0 18px} figure{margin:0 0 18px} figcaption{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#8D1D2C;margin-bottom:6px}
    .c{width:1144px;height:165px;border:1px solid #e6e0d8;border-radius:8px;background-size:1900px auto;background-position:-335px -8px;background-repeat:no-repeat}
  </style><h1>L’icône de la vidéo d’explication, en rouge</h1>
  ${bande('6-rouge-avant', 'Avant · le carré neutre (codé)')}${bande('7-rouge-r1-youtube-survol', 'Après R1 · le rouge de YouTube, au survol (proposé)')}${bande('8-rouge-r2-ruby-survol', 'Après R2 · le Ruby de la marque, au survol')}`);
  await q.evaluate(() => document.fonts.ready);
  await q.screenshot({ path: path.join(SORTIE, '0-rouge-avant-apres.png'), fullPage: true });
  console.log('✓ 0-rouge-avant-apres');
  await b.close();
})();
